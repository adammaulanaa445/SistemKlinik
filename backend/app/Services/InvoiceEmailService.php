<?php

namespace App\Services;

use App\Models\Payment;
use Illuminate\Support\Facades\View;

class InvoiceEmailService
{
    /**
     * Render the invoice as HTML with inline CSS (safe for Gmail).
     */
    public static function html(Payment $payment): string
    {
        $visit = $payment->visit->load([
            'patient.user',
            'doctor.user',
            'polyclinic',
            'medicalRecord.prescription.items.medicine',
        ]);

        $billingService = app(BillingService::class);
        $bill = $billingService->buildBill($visit);

        return View::make('emails.invoice', [
            'payment' => $payment,
            'visit' => $visit,
            'bill' => $bill,
        ])->render();
    }
}
