<?php

namespace App\Http\Requests;

use App\Models\Referral;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateReferralRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'destination_poli_id' => ['required', 'exists:polyclinics,id', Rule::unique('referrals')->where(fn ($q) => $q->where('id', $this->route('id')))->ignore($this->route('id'))],
            'reason' => ['required', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::in(['pending', 'approved', 'rejected', 'cancelled'])],
        ];
    }
}
