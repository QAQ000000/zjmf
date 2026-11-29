<?php

namespace App\Jobs;

use App\Services\Logic\Invoices;
use App\Services\Logic\PaidInvoiceDispatches;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class InvoicePaidJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 10;

    public int $timeout = 90;

    public function __construct(
        public array $payload = []
    ) {}

    public function handle(): void
    {
        $dispatchId = $this->payload['dispatch_id'] ?? null;
        if ($dispatchId === null) {
            $this->fulfill($this->payload, null);

            return;
        }

        $dispatches = app(PaidInvoiceDispatches::class);
        $token = $this->payload['dispatch_token'];
        $dispatch = $dispatches->start($dispatchId, $token);
        if ($dispatch === null) {
            return;
        }

        $fulfilled = $this->fulfill([
            'invoiceid' => $dispatch->invoice_id,
            'email' => (bool) $dispatch->email,
            'is_admin' => (bool) $dispatch->is_admin,
            'queue_req' => ['domain' => $dispatch->domain, 'rootUrl' => $dispatch->root_url],
        ], (int) $dispatch->paid_time);
        $dispatches->finish($dispatchId, $token, $fulfilled ? 'completed' : 'skipped');
    }

    public function failed(?Throwable $error): void
    {
        if (isset($this->payload['dispatch_id'])) {
            app(PaidInvoiceDispatches::class)->finish($this->payload['dispatch_id'], $this->payload['dispatch_token'], 'failed');
        }
    }

    private function fulfill(array $data, ?int $expectedPaidTime): bool
    {
        $attributes = request()->attributes;
        $previous = [];
        foreach (['domain', 'rootUrl'] as $name) {
            if (isset($data['queue_req'][$name])) {
                $key = 'queue_' . $name;
                $previous[$key] = $attributes->get($key);
                $attributes->set($key, $data['queue_req'][$name]);
            }
        }

        try {
            $invoice = new Invoices();
            $invoice->is_admin = (bool) ($data['is_admin'] ?? false);

            return $invoice->processPaidInvoiceFinal($data['invoiceid'] ?? 0, $data['email'] ?? true, $expectedPaidTime);
        } finally {
            foreach ($previous as $key => $value) {
                if ($value === null) {
                    $attributes->remove($key);
                } else {
                    $attributes->set($key, $value);
                }
            }
        }
    }
}
