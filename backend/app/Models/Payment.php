<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use HasFactory;

    protected $fillable = [
        'visit_id', 'payment_code', 'invoice_number', 'invoice_path',
        'amount', 'covered_amount', 'coverage', 'method', 'status', 'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'paid_at' => 'datetime',
        ];
    }

    /**
     * Pasien BPJS: layanan di FKTP ditanggung BPJS (kapitasi), jadi tagihan
     * untuk pasien otomatis Rp 0. Nominal asli disimpan di covered_amount.
     * Diletakkan di model supaya berlaku di mana pun Payment::create() dipanggil.
     */
    protected static function booted(): void
    {
        static::creating(function (Payment $payment) {
            if (($payment->coverage ?? 'umum') === 'bpjs') {
                return;
            }

            $patient = Visit::with('patient')->find($payment->visit_id)?->patient;

            if ($patient && $patient->insurance_type === 'bpjs') {
                $payment->covered_amount = (float) $payment->amount;
                $payment->amount         = 0;
                $payment->coverage       = 'bpjs';
                $payment->method         = 'bpjs';
                $payment->status         = 'lunas';
                $payment->paid_at        = now();
            }
        });
    }

    public function visit()
    {
        return $this->belongsTo(Visit::class);
    }

    public function medicalRecord()
    {
        return $this->belongsTo(MedicalRecord::class);
    }

    public function prescription()
    {
        return $this->belongsTo(Prescription::class);
    }
}