<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Referral extends Model
{
    use HasFactory;

    protected $fillable = [
        'doctor_id',
        'patient_id',
        'medical_record_id',
        'source_poli_id',
        'destination_poli_id',
        'reason',
        'notes',
        'status',
    ];

    protected $casts = [
        'status' => 'string',
    ];

    public function doctor()
    {
        return $this->belongsTo(Doctor::class);
    }

    public function patient()
    {
        return $this->belongsTo(Patient::class);
    }

    public function medicalRecord()
    {
        return $this->belongsTo(MedicalRecord::class);
    }

    public function sourcePolyclinic()
    {
        return $this->belongsTo(Polyclinic::class, 'source_poli_id');
    }

    public function destinationPolyclinic()
    {
        return $this->belongsTo(Polyclinic::class, 'destination_poli_id');
    }

    public function statusHistories()
    {
        return $this->hasMany(ReferralStatusHistory::class);
    }

    public function getStatusLabelAttribute()
    {
        return match ($this->status) {
            'pending' => 'Pending',
            'approved' => 'Disetujui',
            'rejected' => 'Ditolak',
            'cancelled' => 'Dibatalkan',
            default => $this->status,
        };
    }
}
