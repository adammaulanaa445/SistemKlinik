<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateReferralRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'doctor_id' => ['required', 'exists:doctors,id', function ($attribute, $value, $fail) {
                $user = $this->user();
                if ($user->role !== 'dokter') {
                    return;
                }
                $doctor = $user->doctor;
                if (!$doctor || (int) $doctor->id !== (int) $value) {
                    $fail('Dokter tidak memiliki hak untuk mengajukan rujukan.');
                }
            }],
            'patient_id' => ['required', 'exists:patients,id', function ($value, $fail) {
                $user = $this->user();
                if ($user->role !== 'dokter') {
                    return;
                }
                $doctor = $user->doctor;
                if (!$doctor) {
                    return;
                }
                $visit = \App\Models\Visit::where('doctor_id', $doctor->id)
                    ->where('patient_id', $value)
                    ->whereIn('status', ['diperiksa', 'selesai'])
                    ->first();
                if (!$visit) {
                    $fail('Pasien ini belum pernah diperiksa atau dirujuk sebelumnya oleh dokter yang bersangkutan.');
                }
            }],
            'medical_record_id' => ['nullable', 'exists:medical_records,id'],
            'source_poli_id' => ['required', 'exists:polyclinics,id'],
            'destination_poli_id' => ['required', 'exists:polyclinics,id', 'different:source_poli_id'],
            'reason' => ['required', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
