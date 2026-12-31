<?php

namespace App\Services\Logic;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class InvoiceCombination
{
    public function __construct(private readonly InvoiceBalance $balance) {}

    public function preview(int $uid, mixed $selection, bool $allWhenEmpty = false): array
    {
        $ids = $this->ids($selection);
        if ($ids === null || ($ids === [] && !$allWhenEmpty)) {
            return ['invoices' => [], 'total' => 0.0, 'count' => 0];
        }

        $types = (array) config('invoice_type');
        $total = '0.00';
        $rows = [];
        $sources = $this->sources($uid, $ids)->get();
        if ($sources->isEmpty()) {
            return ['invoices' => [], 'total' => 0.0, 'count' => 0];
        }
        $ids = $sources->pluck('id')->all();
        $receipts = $this->balance->netReceiptsByInvoice($ids);
        $items = DB::table('invoice_items')->whereIn('invoice_id', $ids)->where('uid', $uid)
            ->where('delete_time', 0)->orderBy('id')->get(['invoice_id', 'id', 'type', 'description', 'amount'])
            ->groupBy('invoice_id');
        foreach ($sources as $source) {
            $due = $this->balance->unpaidAmountWithReceipts((array) $source, $receipts[$source->id] ?? '0.00');
            $total = bcadd($total, $due, 2);
            $details = [];
            foreach ($items->get($source->id, []) as $item) {
                $details[] = [
                    'id' => $item->id, 'type' => $item->type, 'description' => $item->description,
                    'amount' => $item->amount, 'type_zh' => $types[$item->type] ?? $item->type,
                ];
            }
            $rows[] = ['id' => $source->id, 'subtotal' => $source->subtotal, 'total' => (float) $due, 'items' => $details];
        }

        return ['invoices' => $rows, 'total' => (float) $total, 'count' => count($rows)];
    }

    public function create(int $uid, mixed $selection, ?callable $mayWrite = null): ?array
    {
        $ids = $this->ids($selection);
        if ($ids === null || $uid < 1) {
            return null;
        }

        return DB::transaction(function () use ($uid, $ids, $mayWrite): ?array {
            // Payment of a source takes this same row lock before changing its receipts or status.
            $sources = $this->sources($uid, $ids)->lockForUpdate()->get()->all();
            if ($sources === [] || ($ids !== [] && count($sources) !== count($ids))) {
                return null;
            }
            $client = DB::table('clients')->where('id', $uid)->lockForUpdate()->first();
            if (!$client || ($mayWrite && !$mayWrite((array) $client))) {
                return null;
            }

            $sourceIds = array_column($sources, 'id');
            $parents = array_map(fn ($source) => $this->parentId((array) $source), $sources);
            $parent = $parents[0];
            if ($parent && count(array_unique($parents)) === 1 && $this->linkIds($parent, $uid) === $sourceIds) {
                $existing = $this->liveParent($uid, $parent)->whereIn('status', InvoiceBalance::PAYABLE_STATUSES)->first(['payment']);
                if ($existing) {
                    return ['id' => $parent, 'source_ids' => $sourceIds, 'paid' => false, 'created' => false, 'payment' => $existing->payment];
                }
            }
            if (array_filter($parents)) {
                return null;
            }

            $receipts = $this->balance->netReceiptsByInvoice($sourceIds, lock: true);
            $now = time();
            $total = '0.00';
            $items = [];
            foreach ($sources as $source) {
                $amount = $this->balance->unpaidAmountWithReceipts((array) $source, $receipts[$source->id] ?? '0.00');
                $total = bcadd($total, $amount, 2);
                $items[] = [
                    'uid' => $uid, 'type' => 'combine', 'rel_id' => $source->id,
                    'description' => '合并账单#Invoice ID '.$source->id, 'amount' => $amount,
                    'payment' => $source->payment, 'notes' => '', 'delete_time' => 0, 'due_time' => 0, 'taxed' => 0,
                ];
            }
            $paid = bccomp($total, '0', 2) === 0;
            $invoice = [
                'uid' => $uid, 'invoice_num' => '', 'create_time' => $now, 'update_time' => $now, 'due_time' => $now,
                'paid_time' => $paid ? $now : 0, 'last_capture_attempt' => 0, 'subtotal' => $total,
                'credit' => 0, 'tax' => 0, 'tax2' => 0, 'total' => $total, 'taxrate' => 0, 'taxrate2' => 0,
                'status' => $paid ? 'Paid' : 'Unpaid', 'payment_status' => $paid ? 'Paid' : '',
                'payment' => $client->defaultgateway ?? '', 'notes' => '', 'type' => 'combine',
            ];
            $id = DB::table('invoices')->insertGetId($invoice);
            foreach ($items as &$item) {
                $item['invoice_id'] = $id;
            }
            unset($item);
            DB::table('invoice_items')->insert($items);
            $reserved = DB::table('invoices')->whereIn('id', $sourceIds)->update(['combined_into' => $id]);
            if ($reserved !== count($sourceIds)) {
                throw new RuntimeException('Could not reserve combined invoices');
            }
            if ($paid) {
                $invoices = new Invoices();
                $invoices->is_admin = $mayWrite !== null;
                $this->settle(['id' => $id] + $invoice, $now, $invoices);
                $invoices->recordPaidInvoiceDispatch($id);
            }

            return ['id' => $id, 'source_ids' => $sourceIds, 'paid' => $paid, 'created' => true, 'payment' => $invoice['payment']];
        }, 3);
    }

    public function isReserved(array $invoice): bool
    {
        return $this->parentId($invoice) !== 0;
    }

    /** Only the child's own locked receipt can be returned after the parent refund. */
    public function canRefundReceipt(array $invoice, array $receipt): bool
    {
        $uid = (int) $invoice['uid'];
        if ((int) $receipt['uid'] !== $uid || (int) $receipt['invoice_id'] !== (int) $invoice['id']
            || (int) $receipt['refund'] !== 0 || (int) $receipt['delete_time'] !== 0
            || bccomp((string) $receipt['amount_in'], '0', 2) <= 0) {
            return false;
        }

        $parentId = $this->parentId($invoice);
        if (!$parentId) {
            return true;
        }

        $parent = $this->liveParent($uid, $parentId)->lockForUpdate()->first(['status']);
        if ($parent?->status !== 'Refunded' || !in_array($invoice['status'], ['Paid', 'Refunded'], true)) {
            return false;
        }

        // A second, still open reservation must not be bypassed by a legacy link.
        return !$this->liveParent($uid)->where('id', '<>', $parentId)->where('status', '<>', 'Refunded')
            ->whereIn('id', $this->parentLinks($uid, (int) $invoice['id']))->lockForUpdate()->first(['id']);
    }

    public function canPay(array $invoice): bool
    {
        return $invoice['type'] === 'combine'
            ? $this->lockedChildren($invoice) !== null
            : !$this->isReserved($invoice);
    }

    public function settle(array $invoice, int $paidTime, ?Invoices $fulfillment = null): void
    {
        if ($invoice['type'] !== 'combine') {
            return;
        }

        $children = $this->lockedChildren($invoice);
        if ($children === null) {
            throw new RuntimeException('Combined invoice sources have changed');
        }
        $this->markPaid($children, $paidTime, $fulfillment ?? new Invoices());
    }

    /**
     * Older workers may encounter a combined invoice paid before the upgrade.
     * Only open children still covered by their committed parent can transition.
     */
    public function paidChildren(array $invoice, Invoices $fulfillment): array
    {
        return DB::transaction(function () use ($invoice, $fulfillment): array {
            $parent = $this->liveParent((int) $invoice['uid'], (int) $invoice['id'])->lockForUpdate()->first();
            if (!$parent || $parent->status !== 'Paid' || (int) $parent->paid_time !== (int) $invoice['paid_time']) {
                return [];
            }

            // New payments settle their children before the parent is committed.
            $ids = $this->linkIds((int) $parent->id, (int) $parent->uid);
            $children = DB::table('invoices')->whereIn('id', $ids)->where('uid', $parent->uid)
                ->where('delete_time', 0)->where('is_delete', 0)->orderBy('id')->lockForUpdate()->get();
            $open = $children->filter(static fn ($child) => in_array($child->status, InvoiceBalance::PAYABLE_STATUSES, true));
            if ($open->isNotEmpty()) {
                $pending = $this->lockedChildren((array) $parent, allowLegacyOverage: true);
                if ($pending === null) {
                    throw new RuntimeException('Previously paid combined invoice needs reconciliation');
                }
                $this->markPaid($pending, (int) $parent->paid_time, $fulfillment);
            }

            return $children->filter(static fn ($child) =>
                ($child->status === 'Paid' && (int) $child->paid_time === (int) $parent->paid_time)
                || $open->contains('id', $child->id)
            )->pluck('id')->all();
        }, 3);
    }

    private function markPaid(array $children, int $paidTime, Invoices $fulfillment): void
    {
        foreach ($children as $child) {
            $updated = DB::table('invoices')->where('id', $child->id)->where('status', $child->status)
                ->where('payment_status', '<>', 'Paid')->where('delete_time', 0)->where('is_delete', 0)
                ->update([
                    'status' => 'Paid', 'payment_status' => 'Paid', 'paid_time' => $paidTime, 'update_time' => time(),
                    'total' => bcsub((string) $child->subtotal, (string) $child->credit, 2), 'use_credit_limit' => 0,
                ]);
            if ($updated !== 1) {
                throw new RuntimeException('Combined invoice source could not be settled');
            }

            $fulfillment->recordPaidInvoiceDispatch((int) $child->id, false);
        }
    }

    private function lockedChildren(array $parent, bool $allowLegacyOverage = false): ?array
    {
        $uid = (int) $parent['uid'];
        $links = $this->links($parent['id'], $uid)->get(['rel_id', 'amount']);
        $ids = $links->pluck('rel_id')->all();
        if ($ids === [] || count($ids) !== count(array_unique($ids))) {
            return null;
        }
        $children = $this->sources($uid, $ids)->lockForUpdate()->get()->all();
        if (count($children) !== count($ids)) {
            return null;
        }
        $receipts = $this->balance->netReceiptsByInvoice($ids, lock: true);
        $total = '0.00';
        foreach ($children as $index => $child) {
            $amount = (string) $links[$index]->amount;
            $due = $this->balance->unpaidAmountWithReceipts((array) $child, $receipts[$child->id] ?? '0.00');
            $comparison = bccomp($amount, $due, 2);
            if (($comparison !== 0 && !($allowLegacyOverage && $comparison > 0))
                || $this->parentId((array) $child) !== (int) $parent['id']) {
                return null;
            }
            $total = bcadd($total, $amount, 2);
        }

        return bccomp($total, (string) $parent['subtotal'], 2) === 0 ? $children : null;
    }

    private function sources(int $uid, array $ids): Builder
    {
        return DB::table('invoices')->where('uid', $uid)->where('delete_time', 0)->where('is_delete', 0)
            ->whereIn('status', InvoiceBalance::PAYABLE_STATUSES)->where('payment_status', '<>', 'Paid')
            ->whereNotIn('type', ['combine', 'recharge', 'credit_limit'])
            ->when($ids !== [], fn (Builder $query) => $query->whereIn('id', $ids))->orderBy('id');
    }

    private function links(int $parent, int $uid): Builder
    {
        return DB::table('invoice_items')->where('invoice_id', $parent)->where('uid', $uid)
            ->where('type', 'combine')->where('delete_time', 0)->orderBy('rel_id');
    }

    private function linkIds(int $parent, int $uid): array
    {
        return $this->links($parent, $uid)->pluck('rel_id')->all();
    }

    private function liveParent(int $uid, ?int $id = null): Builder
    {
        return DB::table('invoices')->where('uid', $uid)->where('type', 'combine')->where('delete_time', 0)
            ->where('is_delete', 0)->whereIn('status', [...InvoiceBalance::PAYABLE_STATUSES, 'Paid', 'Refunded'])
            ->when($id !== null, fn (Builder $query) => $query->where('id', $id));
    }

    private function parentId(array $invoice): int
    {
        $uid = (int) $invoice['uid'];
        $parent = (int) ($invoice['combined_into'] ?? 0);
        if ($parent !== 0) {
            $query = $this->liveParent($uid, $parent);
            // A locked source may reveal a marker committed after the transaction's snapshot.
            if ($query->exists() || (DB::transactionLevel() > 0 && $query->sharedLock()->first(['id']))) {
                return $parent;
            }
        }

        // Legacy reservations have no marker. Scope the relation to the same owner.
        return (int) $this->liveParent($uid)->whereIn('id', $this->parentLinks($uid, (int) $invoice['id']))
            ->orderBy('id')->value('id');
    }

    private function parentLinks(int $uid, int $invoiceId): Builder
    {
        return DB::table('invoice_items')->where('uid', $uid)->where('type', 'combine')->where('rel_id', $invoiceId)
            ->where('delete_time', 0)->select('invoice_id');
    }

    private function ids(mixed $selection): ?array
    {
        if ($selection === '' || $selection === null || $selection === []) {
            return [];
        }
        $ids = [];
        foreach ((array) $selection as $value) {
            $id = is_int($value) || is_string($value) ? filter_var($value, FILTER_VALIDATE_INT) : false;
            if ($id === false || $id < 1) {
                return null;
            }
            $ids[$id] = $id;
        }

        return array_values($ids);
    }
}
