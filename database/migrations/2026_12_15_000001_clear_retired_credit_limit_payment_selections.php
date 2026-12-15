<?php

use App\Services\Logic\InvoiceBalance;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // The old payment picker set this flag before a payment was recorded.
        // Settled credit usage and its repayment invoices are accounting records.
        DB::table('invoices')->whereIn('status', InvoiceBalance::PAYABLE_STATUSES)
            ->whereIn('payment_status', ['', 'Unpaid'])->where('paid_time', 0)
            ->where('delete_time', 0)->where('is_delete', 0)->where('type', '<>', 'credit_limit')
            ->where('use_credit_limit', 1)->update(['use_credit_limit' => 0]);
    }

    public function down(): void
    {
        // A stale payment selection cannot be restored reliably.
    }
};
