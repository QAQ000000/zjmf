<?php

namespace App\Services\Renewals;

use App\Services\Logic\InvoiceCombination;
use Illuminate\Support\Facades\DB;

final class RenewalInvoiceOffer
{
    /** Only a clean, unpaid renewal may re-enter checkout. Return the original selection, never client prices. */
    public static function cycles(int $uid, int $id, bool $lock = false): array
    {
        $current = static fn ($q) => $lock ? $q->lockForUpdate() : $q;
        $bill = $current(DB::table('invoices')->where('uid', $uid)->where('id', $id)->where('type', 'renew')
            ->where('status', 'Unpaid')->where('is_delete', 0)->where('delete_time', 0))->first();
        if (! $bill || $bill->paid_time || $bill->invoice_id || $bill->use_credit_limit || $bill->last_capture_attempt || ! empty($bill->suffix)
            || ! in_array($bill->payment_status, ['', 'Unpaid'], true) || bccomp((string) $bill->credit, '0', 2) !== 0
            || bccomp((string) $bill->total, (string) $bill->subtotal, 2) !== 0 || bccomp((string) $bill->total, '0', 2) <= 0
            || app(InvoiceCombination::class)->isReserved((array) $bill)
            || $current(DB::table('accounts')->where('invoice_id', $id))->first(['id'])
            || $current(DB::table('invoicesid_tmp')->where('new_invoicesid', $id))->first(['new_invoicesid'])) {
            return [];
        }
        $items = $current(DB::table('invoice_items')->where('invoice_id', $id))->get();
        $renewals = $items->where('type', 'renew');
        // Legacy renew_cycle has no relid index. Resolve the batch once, then lock only its primary keys.
        $ids = DB::table('renew_cycle')->whereIn('relid', $renewals->pluck('id'))->where('delete_time', 0)->pluck('id');
        $pending = $current(DB::table('renew_cycle')->whereIn('id', $ids)->where('uid', $uid)
            ->where('status', 'Pending')->where('paid', 'N')->where('delete_time', 0)->where('type', 'normal'))->get()->keyBy('relid');
        if (! $ids->count() || $ids->count() !== $renewals->count() || $pending->count() !== $renewals->count()) {
            return [];
        }
        $dues = $current(DB::table('host')->whereIn('id', $renewals->pluck('rel_id'))->where('uid', $uid))->pluck('nextduedate', 'id');
        $cycles = [];
        $sum = '0.00';
        foreach ($items as $item) {
            if ($item->delete_time || (int) $item->uid !== $uid || ! in_array($item->type, ['renew', 'discount'], true)) {
                return [];
            }
            $sum = bcadd($sum, (string) $item->amount, 2);
            if ($item->type !== 'renew') {
                continue;
            }
            $cycle = $pending[$item->id] ?? null;
            $due = $dues[$item->rel_id] ?? null;
            if (! $cycle || ! $due || (int) $cycle->expire_time !== (int) $due || isset($cycles[$item->rel_id])) {
                return [];
            }
            $cycles[$item->rel_id] = $cycle->new_cycle;
        }

        if (bccomp($sum, (string) $bill->total, 2) !== 0 || array_diff($items->pluck('rel_id')->all(), array_keys($cycles))) {
            return [];
        }

        return $cycles;
    }
}
