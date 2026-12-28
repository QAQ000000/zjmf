<?php

namespace App\Jobs;

use App\Services\Logic\InvoiceFulfillmentBusy;
use App\Services\Logic\Invoices;
use App\Services\Logic\PaidInvoiceDispatches;
use App\Support\QueueRequestContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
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

    public function handle(bool $inline = false): void
    {
        $dispatchId = $this->payload['dispatch_id'] ?? null;
        if ($dispatchId === null) {
            if ($this->job !== null) {
                try {
                    app(PaidInvoiceDispatches::class)->fulfillLegacy($this->payload);
                } catch (InvoiceFulfillmentBusy) {
                    // Publication left the durable dispatch pending for recovery.
                }
            } else {
                $this->fulfill($this->payload, null);
            }
            return;
        }

        $lock = Cache::lock('zjmf:paid-invoice-dispatch:'.$dispatchId, $inline ? 300 : $this->timeout + 10);
        if (!$lock->get()) {
            if ($inline || $this->job === null) {
                throw new \RuntimeException('Paid invoice dispatch is already running');
            }
            $this->release(15);
            return;
        }
        try {
            $dispatches = app(PaidInvoiceDispatches::class);
            $token = $this->payload['dispatch_token'];
            $dispatch = $dispatches->start($dispatchId, $token, $inline);
            if ($dispatch === null) {
                return;
            }

            $fulfilled = $this->fulfill([
                'invoiceid' => $dispatch->invoice_id,
                'email' => (bool) $dispatch->email,
                'is_admin' => (bool) $dispatch->is_admin,
                'operation' => $dispatch->operation ?? '',
                'queue_req' => ['domain' => $dispatch->domain, 'rootUrl' => $dispatch->root_url],
            ], (int) $dispatch->paid_time, (int) $dispatchId);
            $dispatches->finish($dispatchId, $token, $fulfilled ? 'completed' : 'skipped', $inline);
        } catch (InvoiceFulfillmentBusy $error) {
            if ($inline || $this->job === null) {
                throw $error;
            }

            $dispatches->defer($dispatchId, $token);
        } finally {
            $lock->release();
        }
    }

    public function failed(?Throwable $error): void
    {
        if (isset($this->payload['dispatch_id'])) {
            app(PaidInvoiceDispatches::class)->finish($this->payload['dispatch_id'], $this->payload['dispatch_token'], 'failed');
        }
    }

    private function fulfill(array $data, ?int $expectedPaidTime, ?int $dispatchId = null): bool
    {
        return QueueRequestContext::run($data, static function () use ($data, $expectedPaidTime, $dispatchId): bool {
            $invoice = new Invoices();
            $invoice->is_admin = (bool) ($data['is_admin'] ?? false);

            if ($dispatchId !== null && ($data['operation'] ?? '') === 'balance_renewal') {
                return $invoice->fulfillBalanceRenewal((int) $data['invoiceid'], $expectedPaidTime, $dispatchId);
            }

            return $invoice->processPaidInvoiceFinal($data['invoiceid'] ?? 0, $data['email'] ?? true, $expectedPaidTime, $dispatchId);
        });
    }
}
