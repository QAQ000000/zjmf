<?php

namespace App\Jobs;

use App\Services\Logic\Invoices;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class InvoicePaidJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public array $payload = []
    ) {}

    public function handle(): void
    {
        $invoice = new Invoices();
        $invoiceId = $this->payload['invoiceid'] ?? 0;
        $email = $this->payload['email'] ?? true;
        $invoice->processPaidInvoiceFinal($invoiceId, $email);
    }
}
