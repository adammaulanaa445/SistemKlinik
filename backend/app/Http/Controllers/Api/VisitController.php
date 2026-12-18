<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Doctor;
use App\Models\DoctorSchedule;
use App\Models\Queue;
use App\Models\Visit;
use App\Services\FollowupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class VisitController extends Controller
{
    private const DAY_MAP = [
        0 => 'minggu',
        1 => 'senin',
        2 => 'selasa',
        3 => 'rabu',
        4 => 'kamis',
        5 => 'jumat',
        6 => 'sabtu',
    ];

    // POST /api/visits — pasien mendaftar kunjungan (petugas/admin bisa pakai patient_id)
    public function store(Request $request)
    {
        $patient = $request->user()->patient;

        // Petugas/admin can create visit on behalf of a patient via patient_id
        if ($request->filled('patient_id') && in_array($request->user()->role, ['petugas', 'admin'])) {
            $patient = \App\Models\Patient::with('user')->find($request->patient_id);
            if (! $patient) {
                return response()->json(['message' => 'Pasien tidak ditemukan'], 404);
            }
        }

        if (! $patient) {
            return response()->json([
                'message' => 'Akun ini bukan akun pasien',
            ], 403);
        }

        // Pasien BPJS: nomor kartu wajib 13 digit angka
        if ($patient->insurance_type === 'bpjs' && ! preg_match('/^\d{13}$/', (string) $patient->bpjs_number)) {
            return response()->json([
                'message' => 'Nomor BPJS pasien belum valid (harus 13 digit angka). Perbarui nomor BPJS pasien terlebih dahulu.',
            ], 422);
        }

        // "Cek data pasien": kalau belum lengkap, wajib diisi sekarang lalu disimpan (input sekali)
        $needsProfile = $this->profileIncomplete($patient);

        $rules = [
            'patient_id'         => 'nullable|exists:patients,id',
            'doctor_id'          => 'required|exists:doctors,id',
            'doctor_schedule_id' => 'nullable|exists:doctor_schedules,id',
            'complaint'          => 'required|string|max:2000',
        ];

        if ($needsProfile) {
            $rules += [
                'nik'        => ['required', 'string', 'size:16', Rule::unique('patients', 'nik')->ignore($patient->id)],
                'gender'     => 'required|in:L,P',
                'birth_date' => 'required|date|before:today',
                'address'    => 'required|string|max:1000',
            ];
        }

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validasi gagal',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $doctor = Doctor::with(['polyclinic', 'schedules'])->findOrFail($request->doctor_id);
        $todayDay = self::DAY_MAP[now()->dayOfWeek] ?? strtolower(now()->englishDayOfWeek);
        $todaySchedules = $doctor->schedules->filter(fn ($s) => strtolower((string) $s->day) === $todayDay);

        $selectedSchedule = null;
        if ($request->filled('doctor_schedule_id')) {
            $selectedSchedule = DoctorSchedule::find($request->doctor_schedule_id);
            if (! $selectedSchedule || $selectedSchedule->doctor_id != $doctor->id) {
                return response()->json([
                    'message' => 'Jadwal tidak sesuai dengan dokter yang dipilih',
                ], 422);
            }
            if (strtolower((string) $selectedSchedule->day) !== $todayDay) {
                return response()->json([
                    'message' => 'Jadwal yang dipilih bukan untuk hari ini (' . ucfirst($todayDay) . ').',
                ], 422);
            }
        }

        // Jika dokter memiliki jadwal di sistem, wajib ada jadwal pada hari ini
        if ($doctor->schedules->count() > 0 && $todaySchedules->isEmpty()) {
            return response()->json([
                'message' => 'Dokter tidak memiliki jadwal praktik pada hari ini (' . ucfirst($todayDay) . ').',
            ], 422);
        }

        $scheduleIdToSave = $selectedSchedule?->id ?? $todaySchedules->first()?->id;

        $result = DB::transaction(function () use ($request, $patient, $doctor, $needsProfile, $scheduleIdToSave) {
            if ($needsProfile) {
                $patient->update($request->only(['nik', 'gender', 'birth_date', 'address']));
            }

            $visit = Visit::create([
                'patient_id'         => $patient->id,
                'doctor_id'          => $doctor->id,
                'polyclinic_id'      => $doctor->polyclinic_id,
                'doctor_schedule_id' => $scheduleIdToSave,
                'visit_date'         => now()->toDateString(),
                'complaint'          => $request->complaint,
                'status'             => 'menunggu',
            ]);

            $queue = Queue::create([
                'visit_id'     => $visit->id,
                'queue_number' => $this->generateQueueNumber($doctor->polyclinic),
                'status'       => 'menunggu',
            ]);

            return [$visit, $queue];
        });

        [$visit, $queue] = $result;

        app(\App\Services\ActivityLogger::class)->log($request->user(), 'create', 'visit', 'Mendaftarkan kunjungan', $visit);

        return response()->json([
            'message' => 'Pendaftaran kunjungan berhasil',
            'data'    => [
                'visit' => $visit->load(['doctor.user', 'polyclinic']),
                'queue' => $queue,
            ],
        ], 201);
    }

    private function profileIncomplete($patient): bool
    {
        return empty($patient->nik)
            || empty($patient->gender)
            || empty($patient->birth_date)
            || empty($patient->address);
    }

    // Format nomor antrian: {queue_code}-{urut 3 digit}, reset tiap hari per poli
    private function generateQueueNumber($polyclinic): string
    {
        $today = now()->toDateString();

        $countToday = Queue::whereHas('visit', function ($query) use ($polyclinic, $today) {
            $query->where('polyclinic_id', $polyclinic->id)
                  ->whereDate('visit_date', $today);
        })->lockForUpdate()->count();

        return $polyclinic->queue_code . '-' . str_pad($countToday + 1, 3, '0', STR_PAD_LEFT);
    }

    // Tempelkan kartu tindak lanjut keputusan dokter, tanpa membocorkan diagnosis ke daftar
    private function attachFollowup(Visit $visit): Visit
    {
        $visit->setAttribute('followup', app(FollowupService::class)->forVisit($visit));
        $visit->unsetRelation('medicalRecord');
        $visit->unsetRelation('patient');

        return $visit;
    }

    // GET /api/visits/my — riwayat kunjungan pasien yang sedang login
    public function myVisits(Request $request)
    {
        $patient = $request->user()->patient;

        if (! $patient) {
            return response()->json([
                'message' => 'Akun ini bukan akun pasien',
            ], 403);
        }

        $visits = Visit::with(['doctor.user', 'polyclinic', 'queue', 'payment', 'medicalRecord.prescription', 'patient'])
            ->where('patient_id', $patient->id)
            ->orderByDesc('created_at')
            ->get()
            ->each(fn ($visit) => $this->attachFollowup($visit));

        return response()->json(['data' => $visits]);
    }

    // GET /api/visits/{id}/queue — status antrian 1 kunjungan (halaman "Antrian Saya")
    public function queueStatus(Request $request, $id)
    {
        $patient = $request->user()->patient;

        if (! $patient) {
            return response()->json(['message' => 'Kunjungan tidak ditemukan'], 404);
        }

        $visit = Visit::with(['doctor.user', 'polyclinic', 'queue', 'payment', 'medicalRecord.prescription', 'patient'])
            ->where('patient_id', $patient->id)
            ->find($id);

        if (! $visit) {
            return response()->json([
                'message' => 'Kunjungan tidak ditemukan',
            ], 404);
        }

        $this->attachFollowup($visit);

        return response()->json(['data' => $visit]);
    }
}