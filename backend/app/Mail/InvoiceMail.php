<?php

namespace App\Mail;

use App\Models\Payment;
use App\Services\InvoiceEmailService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class InvoiceMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Payment $payment)
    {
    }

    public function build()
    {
        $html = InvoiceEmailService::html($this->payment);

        return $this->subject('Invoice ' . $this->payment->invoice_number)
                    ->html($html);
    }
}
