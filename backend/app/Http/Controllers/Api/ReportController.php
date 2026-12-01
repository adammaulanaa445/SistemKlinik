<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Prescription;
use App\Models\Queue;
use App\Models\Visit;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        $today = now()->toDateString();

        $report = [
            'title' => 'Laporan Klinik',
            'period' => [
                'start' => $request->input('from', $today),
                'end' => $request->input('to', $today),
            ],
            'dashboard' => $this->dashboard($today),
            'kunjungan_per_poli_hari_ini' => $this->kunjunganPerPoli($today),
            'kunjungan_per_dokter' => $this->kunjunganPerDokter($today),
            'kunjungan_7_hari' => $this->kunjungan7Hari(),
        ];

        if ($request->filled('from') && $request->filled('to')) {
            $visitQuery = Visit::whereBetween('visit_date', [$request->from, $request->to]);

            if ($request->filled('poli')) {
                $visitQuery->where('polyclinic_id', $request->poli);
            }
            if ($request->filled('q')) {
                $q = $request->q;
                $visitQuery->where(function ($query) use ($q) {
                    $query->whereHas('polyclinic', fn ($qq) => $qq->where('name', 'like', "%{$q}%"))
                        ->orWhereHas('doctor.user', fn ($qq) => $qq->where('name', 'like', "%{$q}%")
                            ->orWhere('email', 'like', "%{$q}%"))
                        ->orWhere('complaint', 'like', "%{$q}%");
                });
            }

            $report['kunjungan_total'] = (clone $visitQuery)->count();

            $paymentBase = Payment::where('status', 'lunas')
                ->whereBetween('paid_at', [
                    $request->from . ' 00:00:00',
                    $request->to . ' 23:59:59',
                ]);

            $report['pendapatan_total'] = (float) (clone $paymentBase)->sum('amount');

            $report['pembayaran_tertentu'] = Payment::where('status', 'belum_bayar')
                ->whereBetween('created_at', [
                    $request->from . ' 00:00:00',
                    $request->to . ' 23:59:59',
                ])
                ->count();
        }

        return response()->json(['data' => $report]);
    }

    public function dashboard($today)
    {
        $visitsToday = Visit::whereDate('visit_date', $today);

        return [
            'total_pasien' => Patient::count(),
            'total_dokter' => Doctor::count(),
            'kunjungan_hari_ini' => (clone $visitsToday)->count(),
            'antrian_menunggu' => Queue::whereHas('visit', fn ($q) => $q->whereDate('visit_date', $today))
                ->where('status', 'menunggu')
                ->count(),
            'pendapatan_hari_ini' => (float) Payment::where('status', 'lunas')
                ->whereDate('paid_at', $today)
                ->sum('amount'),
            'pembayaran_tertunda' => Payment::where('status', 'belum_bayar')->count(),
            'resep_menunggu' => Prescription::whereHas('medicalRecord.visit', fn ($q) => $q->whereDate('visit_date', $today))
                ->where('status', 'menunggu')
                ->count(),
            'resep_selesai' => Prescription::whereHas('medicalRecord.visit', fn ($q) => $q->whereDate('visit_date', $today))
                ->where('status', 'selesai')
                ->count(),
        ];
    }

    public function kunjunganPerPoli($today)
    {
        return Visit::whereDate('visit_date', $today)
            ->join('polyclinics', 'visits.polyclinic_id', '=', 'polyclinics.id')
            ->selectRaw('polyclinics.name as poli, count(*) as total')
            ->groupBy('polyclinics.name')
            ->get();
    }

    public function kunjunganPerDokter($today)
    {
        return Doctor::with(['user', 'polyclinic'])
            ->withCount(['visits' => fn ($q) => $q->whereDate('visit_date', $today)])
            ->get()
            ->map(fn ($d) => [
                'id' => $d->id,
                'name' => $d->user->name ?? '',
                'email' => $d->user->email ?? '',
                'doctor_code' => $d->doctor_code ?? '',
                'specialization' => $d->specialization ?? '',
                'phone' => $d->phone ?? '',
                'poli' => $d->polyclinic->name ?? '',
                'antrian_hari_ini' => (int) $d->visits_count,
            ]);
    }

    public function kunjungan7Hari()
    {
        $start = now()->subDays(6);
        $dates = [];
        $d = $start->copy();
        while ($d->lte(now())) {
            $dates[] = $d->toDateString();
            $d->addDay();
        }

        $result = [];
        foreach ($dates as $date) {
            $result[] = [
                'visit_date' => $date,
                'total' => (int) Visit::whereDate('visit_date', $date)->count(),
            ];
        }

        return $result;
    }
}   