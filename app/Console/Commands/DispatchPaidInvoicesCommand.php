<?php

namespace App\Console\Commands;

use App\Services\Logic\PaidInvoiceDispatches;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DispatchPaidInvoicesCommand extends Command
{
    protected $signature = 'zjmf:dispatch-paid-invoices {invoice? : Local invoice ID} {--diagnose : Inspect long-queued dispatches}
        {--retry-lost= : Reissue a verified lost dispatch by ID, only if no effects were recorded}';

    protected $description = 'Publish pending paid invoice fulfillment jobs';

    public function handle(PaidInvoiceDispatches $dispatches): int
    {
        $invoice = $this->argument('invoice');
        $invoiceId = $invoice === null ? null : filter_var($invoice, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($invoiceId === false) {
            $this->error('Enter a valid invoice ID.');

            return self::FAILURE;
        }

        if ($this->input->hasParameterOption('--retry-lost')) {
            $id = filter_var($this->option('retry-lost'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$invoiceId || !$id || $this->option('diagnose')) {
                $this->error('Specify the invoice and lost dispatch IDs without --diagnose.');

                return self::FAILURE;
            }
            if (!$dispatches->retryLost($invoiceId, $id)) {
                $this->error('Dispatch not reissued. Check invoice, queue and fulfillment records.');

                return self::FAILURE;
            }

            return self::SUCCESS;
        }

        if ($this->option('diagnose')) {
            $this->line('Long-queued dispatches require queue and fulfillment evidence before retry.');
            $dispatches->stalledQueued($invoiceId)
                ->select('id', 'invoice_id', 'paid_time', 'next_dispatch_at')
                ->selectSub(DB::table('paid_invoice_effects')->whereColumn('dispatch_id', 'paid_invoice_dispatches.id')
                    ->selectRaw('COUNT(*)'), 'recorded_effects')
                ->chunkById(100, function ($rows): void {
                    $this->table(['Dispatch', 'Invoice', 'Paid timestamp', 'Publication lease end', 'Recorded effects'],
                        $rows->map(fn ($row) => (array) $row)->all());
                });

            return self::SUCCESS;
        }

        return $dispatches->recover($invoiceId) ? self::SUCCESS : self::FAILURE;
    }
}
