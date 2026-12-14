<?php

namespace App\Services\Billing\Core;

use App\Services\Billing\Admin\InvoiceRefundAmount;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class InvoiceRefundDisplay
{
    public function __construct(private readonly CreditLedger $credit) {}

    public function append(array $invoices): array
    {
        $ids = array_unique(array_column($invoices, 'id'));
        if ($ids === []) {
            return $invoices;
        }

        $refunds = $this->accountRefunds($ids);
        foreach ($this->credit->returnedAfterPayment($ids) as $id => $amount) {
            $refunds[$id] = bcsub((string) ($refunds[$id] ?? '0'), (string) $amount, 2);
        }

        foreach ($invoices as &$invoice) {
            $amount = bcadd((string) ($refunds[$invoice['id']] ?? '0'), '0', 2);
            $invoice['refunded_amount'] = $amount;
            $invoice['partially_refunded'] = ($invoice['status_code'] ?? $invoice['status']) === 'Paid'
                && bccomp($amount, '0', 2) > 0 && bccomp($amount, (string) ($invoice['sub'] ?? $invoice['subtotal']), 2) < 0;
        }

        return $invoices;
    }

    private function accountRefunds(array $ids): array
    {
        return DB::table('accounts as entry')->join('invoices as billed', 'billed.id', '=', 'entry.invoice_id')
            ->whereIn('entry.invoice_id', $ids)->whereColumn('billed.uid', 'entry.uid')
            ->where('entry.refund', '>', 0)->where('entry.amount_out', '>', 0)
            ->where(static function (Builder $query): void {
                $query->where('entry.delete_time', InvoiceRefundAmount::ACTIVE)
                    ->orWhere(static fn (Builder $allocation) => $allocation->where('entry.delete_time', 1)
                        ->whereExists(self::allocationOrigin()));
            })->select('entry.invoice_id')->selectRaw('SUM('.DB::connection()->getQueryGrammar()->wrap('entry.amount_out').') AS amount')
            ->groupBy('entry.invoice_id')->pluck('amount', 'entry.invoice_id')->all();
    }

    private static function allocationOrigin(): Builder
    {
        // A combined refund writes a shadow ledger row on the child with delete_time=1.
        return DB::table('accounts as receipt')->selectRaw('1')
            ->join('invoices as parent', 'parent.id', '=', 'receipt.invoice_id')
            ->join('invoice_items as item', 'item.invoice_id', '=', 'parent.id')
            ->join('accounts as refund', 'refund.invoice_id', '=', 'parent.id')
            ->whereColumn('receipt.id', 'entry.refund')->where('receipt.refund', 0)
            ->whereColumn('receipt.uid', 'entry.uid')->whereColumn('parent.uid', 'entry.uid')
            ->whereColumn('item.uid', 'entry.uid')->whereColumn('item.rel_id', 'entry.invoice_id')
            ->where('parent.type', 'combine')->where('item.type', 'combine')->where('item.delete_time', 0)
            ->whereColumn('refund.refund', 'entry.refund')->whereColumn('refund.uid', 'entry.uid')
            ->whereColumn('refund.create_time', 'entry.create_time')->whereColumn('refund.amount_out', '>=', 'entry.amount_out')
            ->where('refund.delete_time', InvoiceRefundAmount::ACTIVE);
    }
}
