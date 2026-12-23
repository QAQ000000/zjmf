<?php

namespace App\Console\Commands;

use App\Services\Logic\PaidInvoiceDispatches;
use App\Services\Logic\InterruptedInvoiceEffects;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DispatchPaidInvoicesCommand extends Command
{
    protected $signature = 'zjmf:dispatch-paid-invoices {invoice? : Local invoice ID} {--diagnose : Inspect long-queued dispatches}
        {--resume= : Resume a verified interrupted dispatch by ID}
        {--local-renewal= : Manually verified local balance renewal outcome (applied or not-applied)}
        {--retry-lost= : Reissue a verified lost dispatch by ID, only if no effects were recorded}';

    protected $description = 'Publish pending paid invoice fulfillment jobs';

    public function handle(PaidInvoiceDispatches $dispatches, InterruptedInvoiceEffects $interrupted): int
    {
        $invoice = $this->argument('invoice');
        $invoiceId = $invoice === null ? null : filter_var($invoice, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($invoiceId === false) {
            $this->error('Enter a valid invoice ID.');

            return self::FAILURE;
        }

        if ($this->input->hasParameterOption(['--resume', '--local-renewal'])) {
            $id = filter_var($this->option('resume'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $result = $this->option('local-renewal');
            if (!$invoiceId || !$id || $this->option('diagnose') || $this->input->hasParameterOption('--retry-lost')
                || ($this->input->hasParameterOption('--local-renewal') && !in_array($result, ['applied', 'not-applied'], true))
                || !$interrupted->resume($invoiceId, $id, $result)) {
                $this->error('Resume not confirmed. Check payment, dispatch, original operation and queue.');
                return self::FAILURE;
            }
            return self::SUCCESS;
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

            $this->line('Interrupted effects aged at least 300 seconds (balance_renewal item is the host ID).');
            $interrupted->stalled($invoiceId)->orderBy('e.dispatch_id')->orderBy('e.item_id')->orderBy('e.action')
                ->chunk(100, function ($rows): void {
                    $this->table(['Invoice', 'Dispatch', 'Item', 'Action', 'Status', 'Updated timestamp'],
                        $rows->map(fn ($row) => (array) $row)->all());
                });

            return self::SUCCESS;
        }

        return $dispatches->recover($invoiceId) ? self::SUCCESS : self::FAILURE;
    }
}
