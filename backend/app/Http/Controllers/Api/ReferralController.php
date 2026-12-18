<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreateReferralRequest;
use App\Http\Requests\UpdateReferralRequest;
use App\Models\MedicalRecord;
use App\Models\Referral;
use App\Models\ReferralStatusHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ReferralController extends Controller
{
    private array $relations = ['doctor.user', 'patient.user', 'sourcePolyclinic', 'destinationPolyclinic'];

    private function owns($user, Referral $referral): bool
    {
        return match ($user->role) {
            'admin'  => true,
            'dokter' => (int) $referral->doctor_id === (int) optional($user->doctor)->id,
            'pasien' => (int) $referral->patient_id === (int) optional($user->patient)->id,
            default  => false,
        };
    }

    public function index(Request $request)
    {
        $user = $request->user();

        if ($user->role === 'pasien') {
            $patientId = optional($user->patient)->id;
            if (! $patientId) {
                return response()->json(['data' => []], 200);
            }
            $referrals = Referral::with($this->relations)->where('patient_id', $patientId)->orderByDesc('id')->get();
            return response()->json(['data' => $referrals], 200);
        }

        if ($user->role === 'dokter') {
            $referrals = Referral::with($this->relations)
                ->where('doctor_id', optional($user->doctor)->id)
                ->orderByDesc('id')->get();
            return response()->json(['data' => $referrals], 200);
        }

        if ($user->role === 'admin') {
            $referrals = Referral::with($this->relations)->orderByDesc('id')->get();
            return response()->json(['data' => $referrals], 200);
        }

        return response()->json(['message' => 'Akses ditolak'], 403);
    }

    public function show(Request $request, $id)
    {
        $referral = Referral::find($id);
        if (! $referral) {
            return response()->json(['message' => 'Rujukan tidak ditemukan'], 404);
        }

        if (! $this->owns($request->user(), $referral)) {
            return response()->json(['message' => 'Anda tidak berwenang melihat rujukan ini'], 403);
        }

        return response()->json([
            'data' => $referral->load(array_merge($this->relations, [
                'medicalRecord',
                'statusHistories' => fn ($q) => $q->orderByDesc('id'),
            ])),
        ], 200);
    }

    public function store(CreateReferralRequest $request)
    {
        $data   = $request->validated();
        $user   = $request->user();
        $doctor = $user->doctor;

        if (! $doctor) {
            return response()->json(['message' => 'Hanya dokter yang dapat membuat rujukan'], 403);
        }

        $extra = Validator::make($request->only('suggested_hospital'), [
            'suggested_hospital' => 'nullable|string|max:150',
        ]);
        if ($extra->fails()) {
            return response()->json(['message' => 'Validasi gagal', 'errors' => $extra->errors()], 422);
        }

        // Rekam medis harus milik dokter ini dan pasien yang sama
        $record = null;
        if (! empty($data['medical_record_id'])) {
            $record = MedicalRecord::with('visit')->find($data['medical_record_id']);
            if (! $record
                || (int) optional($record->visit)->doctor_id !== (int) $doctor->id
                || (int) optional($record->visit)->patient_id !== (int) $data['patient_id']) {
                return response()->json(['message' => 'Rekam medis tidak sesuai dengan dokter atau pasien rujukan'], 422);
            }
        }

        DB::beginTransaction();
        try {
            $referral = Referral::create([
                'doctor_id'           => $doctor->id, // selalu dokter yang login
                'patient_id'          => $data['patient_id'],
                'medical_record_id'   => $data['medical_record_id'] ?? null,
                'source_poli_id'      => $data['source_poli_id'],
                'destination_poli_id' => $data['destination_poli_id'],
                'reason'              => $data['reason'],
                'notes'               => $data['notes'] ?? null,
                'status'              => 'pending',
            ]);

            if ($request->filled('suggested_hospital')) {
                $referral->forceFill(['suggested_hospital' => $request->input('suggested_hospital')])->save();
            }

            if ($record) {
                $record->forceFill(['decision' => 'rujukan'])->save();
            }

            ReferralStatusHistory::create([
                'referral_id' => $referral->id,
                'from_status' => 'initial',
                'to_status'   => 'pending',
                'changed_by'  => $user->id,
                'note'        => 'Pengajuan rujukan dibuat',
            ]);

            DB::commit();

            return response()->json([
                'message' => 'Rujukan berhasil dibuat',
                'data'    => $referral->load(array_merge($this->relations, [
                    'statusHistories' => fn ($q) => $q->orderByDesc('id'),
                ])),
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json(['message' => 'Gagal membuat rujukan', 'error' => $e->getMessage()], 500);
        }
    }

    public function update(UpdateReferralRequest $request, $id)
    {
        $referral = Referral::find($id);
        if (! $referral) {
            return response()->json(['message' => 'Rujukan tidak ditemukan'], 404);
        }

        $user = $request->user();

        if (! in_array($user->role, ['dokter', 'admin'], true) || ! $this->owns($user, $referral)) {
            return response()->json(['message' => 'Anda tidak berwenang mengubah rujukan ini'], 403);
        }

        if ($request->filled('status')) {
            $newStatus = $request->input('status');

            if ($newStatus === 'approved') {
                return response()->json(['message' => 'Surat rujukan hanya dapat diterbitkan oleh Petugas'], 403);
            }
            if (! in_array($newStatus, ['rejected', 'cancelled'], true)) {
                return response()->json(['message' => 'Status rujukan tidak valid'], 422);
            }
            if ($referral->status !== 'pending' && $user->role !== 'admin') {
                return response()->json(['message' => 'Rujukan yang sudah diproses tidak dapat diubah'], 422);
            }
            if ($referral->status === $newStatus) {
                return response()->json(['message' => 'Status rujukan masih sama dengan yang diberikan'], 422);
            }

            DB::beginTransaction();
            try {
                $from = $referral->status;
                $referral->update(['status' => $newStatus]);

                ReferralStatusHistory::create([
                    'referral_id' => $referral->id,
                    'from_status' => $from,
                    'to_status'   => $newStatus,
                    'changed_by'  => $user->id,
                    'note'        => $request->input('note') ?? 'Status diperbarui',
                ]);

                DB::commit();

                return response()->json([
                    'message' => 'Status rujukan berhasil diperbarui',
                    'data'    => $referral->fresh(array_merge($this->relations, ['statusHistories'])),
                ], 200);
            } catch (\Throwable $e) {
                DB::rollBack();
                return response()->json(['message' => 'Gagal memperbarui status', 'error' => $e->getMessage()], 500);
            }
        }

        if ($referral->status !== 'pending') {
            return response()->json(['message' => 'Rujukan yang sudah diproses tidak dapat diubah'], 422);
        }

        $validated = $request->validated();

        $referral->update([
            'destination_poli_id' => $validated['destination_poli_id'] ?? $referral->destination_poli_id,
            'reason'              => $validated['reason'] ?? $referral->reason,
            'notes'               => $validated['notes'] ?? $referral->notes,
        ]);

        return response()->json([
            'message' => 'Rujukan berhasil diperbarui',
            'data'    => $referral->fresh($this->relations),
        ], 200);
    }

    public function destroy(Request $request, $id)
    {
        $referral = Referral::find($id);
        if (! $referral) {
            return response()->json(['message' => 'Rujukan tidak ditemukan'], 404);
        }

        $user = $request->user();

        if (! in_array($user->role, ['dokter', 'admin'], true) || ! $this->owns($user, $referral)) {
            return response()->json(['message' => 'Anda tidak berwenang menghapus rujukan ini'], 403);
        }

        if ($referral->status === 'approved' && $user->role !== 'admin') {
            return response()->json(['message' => 'Rujukan yang sudah terbit tidak dapat dihapus'], 422);
        }

        $referral->delete();

        return response()->json(['message' => 'Rujukan berhasil dihapus'], 200);
    }

    public function history(Request $request, $id)
    {
        $referral = Referral::find($id);
        if (! $referral) {
            return response()->json(['message' => 'Rujukan tidak ditemukan'], 404);
        }

        if (! $this->owns($request->user(), $referral)) {
            return response()->json(['message' => 'Anda tidak berwenang melihat riwayat rujukan ini'], 403);
        }

        $histories = ReferralStatusHistory::where('referral_id', $referral->id)
            ->with('user')
            ->orderByDesc('id')
            ->get();

        return response()->json(['data' => $histories], 200);
    }
}