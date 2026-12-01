<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Queue;
use App\Models\Referral;
use App\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PetugasController extends Controller
{
    // GET /api/petugas/pasien — daftar pasien (termasuk detail & alergi)
    public function index(Request $request)
    {
        $request->validate(['search' => 'nullable|string|max:100']);

        $query = Patient::with('user')->orderBy('id', 'desc');
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereHas('user', function ($qq) use ($search) {
                    $qq->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                })->orWhere('nik', 'like', "%{$search}%");
            });
        }

        $patients = $query->get();

        return response()->json(['data' => $patients]);
    }

    // GET /api/petugas/pasien/{id} — detail pasien (termasuk alergi)
    public function show($id)
    {
        $patient = Patient::with('user')->find($id);
        if (! $patient) {
            return response()->json(['message' => 'Pasien tidak ditemukan'], 404);
        }

        return response()->json(['data' => $patient]);
    }

    // PATCH /api/petugas/pasien/{id}/allergies — update alergi pasien permanen
    public function updateAllergies(Request $request, $id)
    {
        $patient = Patient::find($id);
        if (! $patient) {
            return response()->json(['message' => 'Pasien tidak ditemukan'], 404);
        }

        $user = $request->user();
        if ($user && $user->role === 'pasien' && (int) $user->patient?->id !== (int) $patient->id) {
            return response()->json(['message' => 'Anda tidak berwenang mengubah data ini'], 403);
        }

        $validated = $request->validate([
            'allergies' => 'sometimes|nullable|string|max:1000',
        ]);

        $patient->update(['allergies' => $validated['allergies'] ?? null]);

        return response()->json([
            'message' => 'Riwayat alergi pasien berhasil diperbarui',
            'data' => $patient->load('user'),
        ]);
    }

    // GET /api/petugas/payments/{id} — detail tagihan lengkap (itemized)
    public function showPayment(Request $request, $id)
    {
        $payment = Payment::with([
            'visit.patient.user',
            'visit.doctor.user',
            'visit.polyclinic',
            'visit.medicalRecord.prescription.items.medicine',
        ])->find($id);

        if (! $payment) {
            return response()->json(['message' => 'Tagihan tidak ditemukan'], 404);
        }

        $user = $request->user();
        if ($user && $user->role === 'pasien' && (int) $user->patient?->id !== (int) $payment->visit?->patient?->id) {
            return response()->json(['message' => 'Tagihan tidak ditemukan'], 404);
        }

        $bill = $this->buildBill($payment->visit);

        return response()->json([
            'data' => $payment,
            'bill' => $bill,
        ]);
    }

    // GET /api/petugas/referrals — daftar rujukan keluar (petugas/admin)
    public function referrals(Request $request)
    {
        $user = $request->user();

        $referrals = Referral::when(
            $user && $user->role === 'pasien',
            fn ($q) => $q->where('patient_id', optional($user->patient)->id)
        )->when(
            $user && $user->role === 'dokter',
            fn ($q) => $q->where('doctor_id', optional($user->doctor)->id)
        )->with([
            'doctor.user',
            'patient.user',
            'sourcePolyclinic',
            'destinationPolyclinic',
            'medicalRecord',
        ])->orderBy('id', 'desc')->get();

        return response()->json(['data' => $referrals], 200);
    }

    // GET /api/petugas/queues/today — daftar antrian hari ini (untuk tab "Antrian")
    public function queuesToday(Request $request)
    {
        $user = $request->user();

        $queues = Queue::with(['visit.patient.user', 'visit.doctor.user', 'visit.polyclinic'])
            ->whereHas('visit', function ($q) use ($request, $user) {
                $q->whereDate('visit_date', now()->toDateString());

                if ($user && $user->role === 'dokter') {
                    $q->where('doctor_id', optional($user->doctor)->id);
                }

                if ($request->filled('polyclinic_id')) {
                    $q->where('polyclinic_id', $request->polyclinic_id);
                }
            })
            ->orderBy('id')
            ->get();

        return response()->json(['data' => $queues]);
    }

    // POST /api/petugas/queues/{id}/call — panggil pasien
    public function call(Request $request, $id)
    {
        $queue = $this->findQueue($request, $id);

        if (! $queue) {
            return response()->json(['message' => 'Antrian tidak ditemukan'], 404);
        }

        if ($queue->status !== 'menunggu') {
            return response()->json([
                'message' => 'Hanya antrian berstatus menunggu yang bisa dipanggil',
            ], 422);
        }

        $queue->update(['status' => 'dipanggil']);

        return response()->json([
            'message' => 'Pasien dipanggil',
            'data' => $queue->fresh(),
        ]);
    }

    // PATCH /api/petugas/queues/{id}/start — mulai pemeriksaan
    public function start(Request $request, $id)
    {
        $queue = $this->findQueue($request, $id);

        if (! $queue) {
            return response()->json(['message' => 'Antrian tidak ditemukan'], 404);
        }

        if ($queue->status !== 'dipanggil') {
            return response()->json([
                'message' => 'Pasien harus dipanggil terlebih dahulu',
            ], 422);
        }

        DB::transaction(function () use ($queue) {
            $queue->update(['status' => 'diproses']);
            $queue->visit->update(['status' => 'diperiksa']);
        });

        return response()->json([
            'message' => 'Pemeriksaan dimulai',
            'data' => $queue->fresh(['visit']),
        ]);
    }

    private function findQueue(Request $request, $id)
    {
        $queue = Queue::with('visit')->find($id);

        if (! $queue) {
            return null;
        }

        $user = $request->user();

        if ($user && $user->role === 'dokter' && $queue->visit?->doctor_id !== optional($user->doctor)->id) {
            return null;
        }

        return $queue;
    }

    private function buildBill(Visit $visit): array
    {
        $consultationFee = (float) config('clinic.consultation_fee');
        $medicines = [];
        $medicineTotal = 0;
        $prescription = optional($visit->medicalRecord)->prescription;

        if ($prescription) {
            foreach ($prescription->items as $item) {
                if (! $item->medicine) {
                    continue;
                }
                $subtotal = $item->quantity * $item->medicine->price;
                $medicines[] = [
                    'medicine' => $item->medicine->name,
                    'quantity' => $item->quantity,
                    'price' => (float) $item->medicine->price,
                    'subtotal' => (float) $subtotal,
                ];
                $medicineTotal += $subtotal;
            }
        }

        return [
            'consultation_fee' => $consultationFee,
            'medicines' => $medicines,
            'medicine_total' => (float) $medicineTotal,
            'total' => $consultationFee + $medicineTotal,
        ];
    }
}