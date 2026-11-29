<?php

namespace App\Console\Commands;

use App\Services\Logic\PaidInvoiceDispatches;
use Illuminate\Console\Command;

class DispatchPaidInvoicesCommand extends Command
{
    protected $signature = 'zjmf:dispatch-paid-invoices {invoice? : Local invoice ID}';

    protected $description = 'Publish pending paid invoice fulfillment jobs';

    public function handle(PaidInvoiceDispatches $dispatches): int
    {
        $invoice = $this->argument('invoice');
        $invoiceId = $invoice === null ? null : filter_var($invoice, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($invoiceId === false) {
            $this->error('Enter a valid invoice ID.');

            return self::FAILURE;
        }

        return $dispatches->recover($invoiceId) ? self::SUCCESS : self::FAILURE;
    }
}
