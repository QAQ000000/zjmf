<?php

namespace App\Services\Logic;

use Illuminate\Support\Facades\DB;

final class InvoiceClosureGuard
{
    /** The caller holds the invoice lock used by payment and combination writers. */
    public static function protects(array $invoice): bool
    {
        // Legacy recharge replacement returned the balance before marking the invoice abandoned.
        if ($invoice['type'] === 'recharge' && (int) $invoice['is_delete'] === 1
            && bccomp((string) $invoice['credit'], '0', 2) > 0) {
            return true;
        }

        return (int) ($invoice['paid_time'] ?? 0) > 0
            || app(InvoiceCombination::class)->isReserved($invoice)
            || DB::table('accounts')->where('invoice_id', $invoice['id'])->where('delete_time', 0)
                ->where('amount_in', '>', 0)->lockForUpdate()->first(['id']) !== null;
    }
}
