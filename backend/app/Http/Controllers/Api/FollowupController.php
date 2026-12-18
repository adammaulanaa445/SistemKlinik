<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MedicalRecord;
use App\Models\Referral;
use App\Models\ReferralStatusHistory;
use App\Services\ActivityLogger;
use App\Services\FollowupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class FollowupController extends Controller
{
    // GET /api/petugas/followups — rujukan menunggu surat + rawat inap menunggu konfirmasi
    public function index()
    {
        $referrals = Referral::with(['patient.user', 'doctor.user', 'sourcePolyclinic', 'destinationPolyclinic'])
            ->where(function ($q) {
                $q->where('status', 'pending')
                    ->orWhere(function ($qq) {
                        $qq->where('status', 'approved')->where('issued_at', '>=', now()->subDays(7));
                    });
            })
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->get()
            ->map(fn ($r) => [
                'id'                   => $r->id,
                'status'               => $r->status,
                'patient_id'           => $r->patient_id,
                'patient_name'         => optional(optional($r->patient)->user)->name,
                'patient_nik'          => optional($r->patient)->nik,
                'insurance_type'       => optional($r->patient)->insurance_type,
                'bpjs_number'          => optional($r->patient)->bpjs_number,
                'doctor_name'          => optional(optional($r->doctor)->user)->name,
                'source_poli'          => optional($r->sourcePolyclinic)->name,
                'destination_poli'     => optional($r->destinationPolyclinic)->name,
                'reason'               => $r->reason,
                'notes'                => $r->notes,
                'suggested_hospital'   => $r->suggested_hospital,
                'destination_hospital' => $r->destination_hospital,
                'letter_number'        => $r->letter_number,
                'issued_at'            => FollowupService::iso($r->issued_at),
                'created_at'           => FollowupService::iso($r->created_at),
            ])->values();

        $inpatients = MedicalRecord::with(['visit.patient.user', 'visit.doctor.user', 'visit.polyclinic'])
            ->where('decision', 'rawat_inap')
            ->where('created_at', '>=', now()->subDays(7))
            ->orderByRaw("CASE WHEN inpatient_status = 'menunggu_konfirmasi' THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->get()
            ->map(fn ($m) => [
                'id'               => $m->id,
                'visit_id'         => $m->visit_id,
                'patient_name'     => optional(optional(optional($m->visit)->patient)->user)->name,
                'patient_nik'      => optional(optional($m->visit)->patient)->nik,
                'doctor_name'      => optional(optional(optional($m->visit)->doctor)->user)->name,
                'poli'             => optional(optional($m->visit)->polyclinic)->name,
                'inpatient_notes'  => $m->inpatient_notes,
                'inpatient_status' => $m->inpatient_status,
                'room_note'        => $m->inpatient_room_note,
                'confirmed_at'     => FollowupService::iso($m->inpatient_confirmed_at),
                'created_at'       => FollowupService::iso($m->created_at),
            ])->values();

        return response()->json([
            'data' => [
                'referrals'  => $referrals,
                'inpatients' => $inpatients,
                'summary'    => [
                    'pending_referrals'  => $referrals->where('status', 'pending')->count(),
                    'pending_inpatients' => $inpatients->where('inpatient_status', 'menunggu_konfirmasi')->count(),
                ],
            ],
        ]);
    }

    // PATCH /api/petugas/referrals/{id}/issue — petugas finalisasi RS tujuan & terbitkan surat
    public function issueReferral(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'destination_hospital' => 'required|string|max:150',
            'notes'                => 'nullable|string|max:1000',
        ], [
            'destination_hospital.required' => 'Nama rumah sakit tujuan wajib diisi.',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Validasi gagal', 'errors' => $validator->errors()], 422);
        }

        $result = DB::transaction(function () use ($request, $id) {
            $referral = Referral::lockForUpdate()->find($id);

            if (! $referral) {
                return ['error' => 'Rujukan tidak ditemukan', 'code' => 404];
            }
            if ($referral->status !== 'pending') {
                return ['error' => 'Surat rujukan ini sudah diproses', 'code' => 422];
            }

            $count  = Referral::whereDate('issued_at', now()->toDateString())->lockForUpdate()->count() + 1;
            $number = 'RJK-' . now()->format('Ymd') . '-' . str_pad($count, 3, '0', STR_PAD_LEFT);

            $referral->forceFill([
                'status'               => 'approved',
                'destination_hospital' => $request->destination_hospital,
                'notes'                => $request->filled('notes') ? $request->notes : $referral->notes,
                'letter_number'        => $number,
                'issued_at'            => now(),
                'issued_by'            => $request->user()->id,
            ])->save();

            ReferralStatusHistory::create([
                'referral_id' => $referral->id,
                'from_status' => 'pending',
                'to_status'   => 'approved',
                'changed_by'  => $request->user()->id,
                'note'        => 'Surat rujukan diterbitkan petugas ke ' . $request->destination_hospital,
            ]);

            return ['referral' => $referral];
        });

        if (isset($result['error'])) {
            return response()->json(['message' => $result['error']], $result['code']);
        }

        app(ActivityLogger::class)->log($request->user(), 'issue', 'referral', 'Menerbitkan surat rujukan', $result['referral']);

        return response()->json([
            'message' => 'Surat rujukan berhasil diterbitkan',
            'data'    => $result['referral']->fresh(['patient.user', 'doctor.user', 'sourcePolyclinic', 'destinationPolyclinic']),
        ]);
    }

    // PATCH /api/petugas/inpatients/{id}/confirm — {id} = medical_record_id
    public function confirmInpatient(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'room_note' => 'nullable|string|max:150',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Validasi gagal', 'errors' => $validator->errors()], 422);
        }

        $record = MedicalRecord::find($id);

        if (! $record || $record->decision !== 'rawat_inap') {
            return response()->json(['message' => 'Data rawat inap tidak ditemukan'], 404);
        }
        if ($record->inpatient_status === 'dikonfirmasi') {
            return response()->json(['message' => 'Rawat inap ini sudah dikonfirmasi'], 422);
        }

        $record->forceFill([
            'inpatient_status'       => 'dikonfirmasi',
            'inpatient_room_note'    => $request->room_note,
            'inpatient_confirmed_at' => now(),
            'inpatient_confirmed_by' => $request->user()->id,
        ])->save();

        app(ActivityLogger::class)->log($request->user(), 'confirm', 'inpatient', 'Mengonfirmasi rawat inap/observasi', $record);

        return response()->json(['message' => 'Masuk rawat inap berhasil dikonfirmasi']);
    }

    // GET /api/referrals/{id}/letter — data surat rujukan untuk dicetak (hanya jika sudah terbit)
    public function letter(Request $request, $id)
    {
        $referral = Referral::with(['patient.user', 'doctor.user', 'sourcePolyclinic', 'destinationPolyclinic'])->find($id);

        if (! $referral) {
            return response()->json(['message' => 'Rujukan tidak ditemukan'], 404);
        }

        $user = $request->user();

        if ($user->role === 'pasien' && (int) $referral->patient_id !== (int) optional($user->patient)->id) {
            return response()->json(['message' => 'Rujukan tidak ditemukan'], 404);
        }
        if ($user->role === 'dokter' && (int) $referral->doctor_id !== (int) optional($user->doctor)->id) {
            return response()->json(['message' => 'Rujukan tidak ditemukan'], 404);
        }

        if ($referral->status !== 'approved') {
            return response()->json(['message' => 'Surat rujukan belum diterbitkan oleh Petugas'], 422);
        }

        $patient = $referral->patient;

        return response()->json([
            'data' => [
                'letter_number' => $referral->letter_number,
                'issued_at'     => FollowupService::iso($referral->issued_at),
                'clinic'        => [
                    'name'    => config('clinic.name'),
                    'address' => config('clinic.address'),
                    'phone'   => config('clinic.phone'),
                ],
                'patient' => [
                    'name'           => optional(optional($patient)->user)->name,
                    'nik'            => optional($patient)->nik,
                    'gender'         => optional($patient)->gender,
                    'birth_date'     => optional($patient)->birth_date ? substr((string) $patient->birth_date, 0, 10) : null,
                    'address'        => optional($patient)->address,
                    'phone'          => optional($patient)->phone,
                    'insurance_type' => optional($patient)->insurance_type,
                    'bpjs_number'    => optional($patient)->bpjs_number,
                ],
                'doctor' => [
                    'name'           => optional(optional($referral->doctor)->user)->name,
                    'specialization' => optional($referral->doctor)->specialization,
                ],
                'source_poli'          => optional($referral->sourcePolyclinic)->name,
                'destination_poli'     => optional($referral->destinationPolyclinic)->name,
                'destination_hospital' => $referral->destination_hospital,
                'reason'               => $referral->reason,
                'notes'                => $referral->notes,
            ],
        ]);
    }
}