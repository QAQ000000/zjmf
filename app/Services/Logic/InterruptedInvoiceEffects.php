<?php

namespace App\Services\Logic;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class InterruptedInvoiceEffects
{
    public function stalled(?int $invoiceId): Builder
    {
        return DB::table('paid_invoice_effects as e')->join('paid_invoice_dispatches as d', 'd.id', '=', 'e.dispatch_id')
            ->join('invoices as i', 'i.id', '=', 'd.invoice_id')->whereColumn('i.paid_time', 'd.paid_time')
            ->where('i.status', 'Paid')->where('i.delete_time', 0)->where('i.is_delete', 0)
            ->whereIn('d.status', ['pending', 'queued', 'failed'])->where('d.next_dispatch_at', '<=', now()->timestamp)
            ->whereIn('e.status', ['running', 'unknown'])->where('e.updated_at', '<=', now()->timestamp - 300)
            ->whereNotIn('e.action', ['paid_hook', 'before_email_hook'])
            ->when($invoiceId !== null, fn (Builder $query) => $query->where('d.invoice_id', $invoiceId))
            ->select('d.invoice_id', 'e.dispatch_id', 'e.item_id', 'e.action', 'e.status', 'e.updated_at');
    }

    public function resume(int $invoiceId, int $dispatchId, ?string $localResult): bool
    {
        try {
            $reset = Cache::lock('zjmf:paid-invoice-dispatch:'.$dispatchId, 100)->get(function () use ($invoiceId, $dispatchId, $localResult) {
                // Exclude both the billing worker and its asynchronous receiver while replacing the token.
                return app(InvoiceFulfillmentLock::class)->refund($invoiceId, fn () => DB::transaction(
                    fn () => $this->reset($invoiceId, $dispatchId, $localResult)
                ));
            });
        } catch (InvoiceFulfillmentBusy) {
            return false;
        }
        if (!$reset) {
            return false;
        }
        Log::notice('Resuming interrupted paid invoice', compact('invoiceId', 'dispatchId', 'localResult'));
        return app(PaidInvoiceDispatches::class)->publish($dispatchId);
    }

    private function reset(int $invoiceId, int $dispatchId, ?string $localResult): bool
    {
        $effects = $this->stalled($invoiceId)->where('d.id', $dispatchId)->lockForUpdate()->get();
        if ($effects->isEmpty()) {
            return false;
        }
        if ($localResult !== null) {
            if ($effects->count() !== 1 || $effects->first()->action !== 'balance_renewal'
                || !$this->confirmLocal($invoiceId, $dispatchId, (int) $effects->first()->item_id, $localResult)) {
                return false;
            }
        } else {
            foreach ($effects as $effect) {
                if ($effect->action === 'balance_renewal') {
                    $item = $this->renewalItem($invoiceId, $dispatchId, (int) $effect->item_id);
                    if (!$item || !DB::table('paid_upstream_renewals')->where('invoice_item_id', $item->id)
                        ->where('host_id', $effect->item_id)->exists()) {
                        return false;
                    }
                } elseif (!in_array($effect->action, ['renew', 'upgrade', 'dcim_add_on'], true)) {
                    return false;
                }
            }
        }
        DB::table('paid_invoice_dispatches')->where('id', $dispatchId)
            ->update(['status' => 'pending', 'dispatch_token' => '', 'next_dispatch_at' => 0]);
        return true;
    }

    private function renewalItem(int $invoiceId, int $dispatchId, int $hostId): ?object
    {
        return DB::table('invoice_items as item')->join('invoices as i', 'i.id', '=', 'item.invoice_id')
            ->join('paid_invoice_dispatches as d', 'd.invoice_id', '=', 'i.id')
            ->join('renew_cycle as c', 'c.relid', '=', 'item.id')
            ->where('d.id', $dispatchId)->where('d.operation', 'balance_renewal')->where('i.id', $invoiceId)
            ->where('item.type', 'renew')->whereColumn('item.uid', 'i.uid')->where('item.rel_id', $hostId)
            ->where('item.delete_time', 0)->where('c.delete_time', 0)->where('c.paid', 'Y')->where('c.status', 'Pending')
            ->lockForUpdate()->first(['item.id', 'item.uid']);
    }

    private function confirmLocal(int $invoiceId, int $dispatchId, int $hostId, string $result): bool
    {
        $item = $this->renewalItem($invoiceId, $dispatchId, $hostId);
        if (!$item || !in_array($result, ['applied', 'not-applied'], true)
            || DB::table('paid_upstream_renewals')->where('invoice_item_id', $item->id)->exists()) {
            return false;
        }
        $host = HostUpstreamBinding::forHost($hostId);
        if (!$host || (int) $host['uid'] !== (int) $item->uid || PaidUpstreamRenewal::tracks($host)
            || !in_array($host['domainstatus'], ['Active', 'Suspended'], true)) {
            return false;
        }
        $record = (new RunMap())->findRecord($hostId, 5, (int) $item->id);
        $args = json_decode($record['active_type_param'] ?? '{}', true)['arguments'] ?? [];
        $binding = HostUpstreamBinding::identity($host) + ['productid' => (int) $host['productid']];
        if (($args['balance_renewal_dispatch_id'] ?? null) !== $dispatchId || ($args['binding'] ?? null) !== $binding) {
            return false;
        }
        // Resolve only the driver call. The worker still checks the host and finishes the cycle.
        return DB::table('paid_invoice_effects')->where('dispatch_id', $dispatchId)->where('item_id', $hostId)
            ->where('action', 'balance_renewal')->whereIn('status', ['running', 'unknown'])
            ->update(['status' => $result === 'applied' ? 'completed' : 'pending',
                'last_error' => 'Operator verified '.$result, 'updated_at' => now()->timestamp]) === 1;
    }
}
