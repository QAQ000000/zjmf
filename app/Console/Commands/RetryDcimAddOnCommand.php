<?php

namespace App\Console\Commands;

use App\Services\Logic\DcimAddOnDelivery;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RetryDcimAddOnCommand extends Command
{
    protected $signature = 'zjmf:retry-dcim-add-on {invoice : Local DCIM add-on invoice ID}';

    protected $description = 'Resume a pending paid DCIM add-on delivery';

    public function handle(DcimAddOnDelivery $delivery): int
    {
        $invoiceId = filter_var($this->argument('invoice'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($invoiceId === false) {
            $this->error('Enter a valid invoice ID.');

            return self::FAILURE;
        }

        $purchase = DB::table('dcim_buy_record')->where('invoiceid', $invoiceId);
        $record = $purchase->first();
        if ($record === null) {
            $this->error('DCIM add-on purchase not found.');

            return self::FAILURE;
        }

        if ($record->delivery_status === DcimAddOnDelivery::PENDING) {
            $delivery->deliver($invoiceId);
            $record = $purchase->first() ?? $record;
        }

        $state = $record->delivery_status;
        $outcome = "DCIM add-on delivery state: {$state}.";
        if ($record->upstream_invoice_id > 0) {
            $outcome .= " Upstream invoice ID: {$record->upstream_invoice_id}.";
        }
        if ($state === DcimAddOnDelivery::DELIVERED) {
            $this->info($outcome);

            return self::SUCCESS;
        }

        $this->warn($outcome);
        if ($state === DcimAddOnDelivery::REVIEW || $state === DcimAddOnDelivery::PROCESSING) {
            $this->warn('Check the provider result and confirm whether the worker is still running before reconciling this purchase.');
        }

        return self::FAILURE;
    }
}
