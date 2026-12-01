<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreateReferralRequest;
use App\Http\Requests\UpdateReferralRequest;
use App\Models\Referral;
use App\Models\ReferralStatusHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReferralController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        if ($user->role === 'pasien') {
            $referrals = Referral::where('patient_id', $user->patient->id)
                ->orderBy('id', 'desc')
                ->get()
                ->load(['doctor.user', 'patient.user', 'sourcePolyclinic', 'destinationPolyclinic']);
            return response()->json(['data' => $referrals], 200);
        }

        if ($user->role === 'dokter') {
            $referrals = Referral::where('doctor_id', optional($user->doctor)->id)
                ->orderBy('id', 'desc')
                ->get()
                ->load(['doctor.user', 'patient.user', 'sourcePolyclinic', 'destinationPolyclinic']);
            return response()->json(['data' => $referrals], 200);
        }

        if ($user->role === 'admin') {
            $referrals = Referral::with(['doctor.user', 'patient.user', 'sourcePolyclinic', 'destinationPolyclinic'])
                ->orderBy('id', 'desc')
                ->get();
            return response()->json(['data' => $referrals], 200);
        }

        return response()->json(['message' => 'Akses ditolak'], 403);
    }

    public function show(Request $request, $id)
    {
        $referral = Referral::find($id);
        if (!$referral) {
            return response()->json(['message' => 'Rujukan tidak ditemukan'], 404);
        }

        $user = $request->user();

        if ($user->role === 'pasien') {
            if ((int) $referral->patient_id !== (int) $user->patient->id) {
                return response()->json(['message' => 'Anda tidak berwenang melihat rujukan ini'], 403);
            }
        }

        if ($user->role === 'dokter') {
            if ((int) $referral->doctor_id !== (int) optional($user->doctor)->id) {
                return response()->json(['message' => 'Anda tidak berwenang melihat rujukan ini'], 403);
            }
        }

        if ($user->role === 'admin') {
            // admin dapat melihat seluruh rujukan
        }

        return response()->json([
            'data' => $referral->load([
                'doctor.user',
                'patient.user',
                'sourcePolyclinic',
                'destinationPolyclinic',
                'medicalRecord',
                'statusHistories' => fn ($q) => $q->orderBy('id', 'desc'),
            ]),
        ], 200);
    }

    public function store(CreateReferralRequest $request)
    {
        $data = $request->validated();

        DB::beginTransaction();
        try {
            $referral = Referral::create([
                'doctor_id' => $data['doctor_id'],
                'patient_id' => $data['patient_id'],
                'medical_record_id' => $data['medical_record_id'] ?? null,
                'source_poli_id' => $data['source_poli_id'],
                'destination_poli_id' => $data['destination_poli_id'],
                'reason' => $data['reason'],
                'notes' => $data['notes'] ?? null,
                'status' => 'pending',
            ]);

            ReferralStatusHistory::create([
                'referral_id' => $referral->id,
                'from_status' => 'initial',
                'to_status' => 'pending',
                'changed_by' => $request->user()->id,
                'note' => 'Pengajuan rujukan dibuat',
            ]);

            DB::commit();

            return response()->json([
                'message' => 'Rujukan berhasil dibuat',
                'data' => $referral->load([
                    'doctor.user',
                    'patient.user',
                    'sourcePolyclinic',
                    'destinationPolyclinic',
                    'statusHistories' => fn ($q) => $q->orderBy('id', 'desc'),
                ]),
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json(['message' => 'Gagal membuat rujukan', 'error' => $e->getMessage()], 500);
        }
    }

    public function update(UpdateReferralRequest $request, $id)
    {
        $referral = Referral::find($id);
        if (!$referral) {
            return response()->json(['message' => 'Rujukan tidak ditemukan'], 404);
        }

        $user = $request->user();

        if ($user->role === 'dokter') {
            if ((int) $referral->doctor_id !== (int) optional($user->doctor)->id) {
                return response()->json(['message' => 'Anda tidak berwenang mengubah rujukan ini'], 403);
            }
        }

        if ($user->role === 'admin') {
            // admin dapat mengubah rujukan
        }

        if ($user->role === 'pasien') {
            if ((int) $referral->patient_id !== (int) $user->patient->id) {
                return response()->json(['message' => 'Anda tidak berwenang mengubah rujukan ini'], 403);
            }
        }

        if ($request->has('status') && in_array($request->input('status'), ['approved', 'rejected', 'cancelled'])) {
            if ($referral->status === $request->input('status')) {
                return response()->json(['message' => 'Status rujukan masih sama dengan yang diberikan'], 422);
            }

            DB::beginTransaction();
            try {
                $referral->update(['status' => $request->input('status')]);

                ReferralStatusHistory::create([
                    'referral_id' => $referral->id,
                    'from_status' => $referral->status,
                    'to_status' => $request->input('status'),
                    'changed_by' => $request->user()->id,
                    'note' => $request->input('note') ?? 'Status diperbarui',
                ]);

                DB::commit();

                return response()->json([
                    'message' => 'Status rujukan berhasil diperbarui',
                    'data' => $referral->fresh(['doctor.user', 'patient.user', 'sourcePolyclinic', 'destinationPolyclinic', 'statusHistories']),
                ], 200);
            } catch (\Throwable $e) {
                DB::rollBack();
                return response()->json(['message' => 'Gagal memperbarui status', 'error' => $e->getMessage()], 500);
            }
        }

        $validated = $request->validated();

        $referral->update([
            'destination_poli_id' => $validated['destination_poli_id'] ?? $referral->destination_poli_id,
            'reason' => $validated['reason'] ?? $referral->reason,
            'notes' => $validated['notes'] ?? $referral->notes,
        ]);

        return response()->json([
            'message' => 'Rujukan berhasil diperbarui',
            'data' => $referral->fresh(['doctor.user', 'patient.user', 'sourcePolyclinic', 'destinationPolyclinic']),
        ], 200);
    }

    public function destroy(Request $request, $id)
    {
        $referral = Referral::find($id);
        if (!$referral) {
            return response()->json(['message' => 'Rujukan tidak ditemukan'], 404);
        }

        $user = $request->user();

        if ($user->role === 'dokter') {
            if ((int) $referral->doctor_id !== (int) optional($user->doctor)->id) {
                return response()->json(['message' => 'Anda tidak berwenang menghapus rujukan ini'], 403);
            }
        }

        if ($user->role === 'admin') {
            // admin dapat menghapus rujukan
        }

        if ($user->role === 'pasien') {
            if ((int) $referral->patient_id !== (int) $user->patient->id) {
                return response()->json(['message' => 'Anda tidak berwenang menghapus rujukan ini'], 403);
            }
        }

        $referral->delete();

        return response()->json(['message' => 'Rujukan berhasil dihapus'], 200);
    }

    public function history(Request $request, $id)
    {
        $referral = Referral::find($id);
        if (!$referral) {
            return response()->json(['message' => 'Rujukan tidak ditemukan'], 404);
        }

        $user = $request->user();

        if ($user->role === 'dokter') {
            if ((int) $referral->doctor_id !== (int) optional($user->doctor)->id) {
                return response()->json(['message' => 'Anda tidak berwenang melihat riwayat rujukan ini'], 403);
            }
        }

        if ($user->role === 'pasien') {
            if ((int) $referral->patient_id !== (int) $user->patient->id) {
                return response()->json(['message' => 'Anda tidak berwenang melihat riwayat rujukan ini'], 403);
            }
        }

        if ($user->role === 'admin') {
            // admin dapat melihat riwayat seluruh rujukan
        }

        $histories = ReferralStatusHistory::where('referral_id', $referral->id)
            ->with('user')
            ->orderBy('id', 'desc')
            ->get();

        return response()->json(['data' => $histories], 200);
    }
}
