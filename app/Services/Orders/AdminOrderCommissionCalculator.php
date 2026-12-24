<?php

namespace App\Services\Orders;

use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class AdminOrderCommissionCalculator
{
    public function calculate(array $orders, Closure $loadLadder, ?Builder $supplierProducts = null): array
    {
        $invoiceIds = [];
        $upgradeOrderIds = [];
        foreach ($orders as $order) {
            if ($this->isCommissionable($order)) {
                $invoiceIds[(int) $order['invoiceid']] = true;
                if ($order['type'] === 'upgrade') {
                    $upgradeOrderIds[] = (int) $order['id'];
                }
            }
        }

        $invoiceHosts = $this->invoiceHosts(array_keys($invoiceIds), $supplierProducts);
        [$upgradeHosts, $upgradeAmounts] = $this->upgradeHosts($upgradeOrderIds, $supplierProducts);
        $productIds = [];
        foreach ([$invoiceHosts, $upgradeHosts] as $hostGroups) {
            foreach ($hostGroups as $hosts) {
                foreach ($hosts as $host) {
                    if ($host->product_id !== null) {
                        $productIds[$host->product_id] = true;
                    }
                }
            }
        }
        $rates = $this->productRates(array_keys($productIds));
        $refunds = $invoiceIds === [] ? [] : DB::table('accounts')
            ->whereIntegerInRaw('invoice_id', array_keys($invoiceIds))->where('refund', '>', 0)
            ->selectRaw('invoice_id, SUM(amount_out) AS total')->groupBy('invoice_id')->pluck('total', 'invoice_id')->all();

        $pageAmount = 0;
        $ladders = [];
        foreach ($orders as &$order) {
            $pageAmount = bcadd($order['am'], $pageAmount, 2);
            $sellerId = $order['sale_id'];
            $sellerKey = $sellerId ?? '';
            if (!array_key_exists($sellerKey, $ladders)) {
                $ladders[$sellerKey] = $loadLadder($sellerId);
            }
            $order['ladder'] = $ladders[$sellerKey];
            if (!$this->isCommissionable($order)) {
                $order['flag'] = false;
                $order['sum'] = $order['prefix'].'0.00'.$order['suffix'];
                continue;
            }

            $invoiceId = $order['invoiceid'];
            $hosts = $invoiceHosts[$invoiceId] ?? [];
            $lines = $order['type'] === 'upgrade' ? ($upgradeHosts[$order['id']] ?? []) : $hosts;
            $ladderRate = !empty($order['ladder']['turnover']['turnover']) ? $order['ladder']['turnover']['bates'] / 100 : 0;
            [$base, $ladder] = $this->amounts(
                $lines, $hosts, $upgradeAmounts, $rates, $refunds[$invoiceId] ?? 0, $ladderRate, $supplierProducts === null,
            );
            $order['sum2'] = $order['prefix'].number_format($base, 2, '.', '').$order['suffix'];
            $order['flag'] = true;
            $order['sum'] = $order['sum2'];
            if ($ladder > 0) {
                $order['sum'] = $order['prefix'].bcadd($base, $ladder, 2).$order['suffix'];
                $order['sum1'] = $order['prefix'].number_format($ladder, 2, '.', '').$order['suffix'];
            }
        }

        return ['list' => $orders, 'price' => $pageAmount];
    }

    private function isCommissionable(array $order): bool
    {
        return $order['status'] === 'Paid' && ($order['use_credit_limit'] == 0
            || ($order['use_credit_limit'] == 1 && $order['invoice_id'] > 0));
    }

    private function invoiceHosts(array $invoiceIds, ?Builder $supplierProducts): array
    {
        if ($invoiceIds === []) {
            return [];
        }

        $amounts = DB::table('invoice_items')->whereIntegerInRaw('invoice_id', $invoiceIds)
            ->select('invoice_id', 'rel_id')
            ->selectRaw('SUM(CASE WHEN type <> ? THEN amount ELSE 0 END) AS total', ['renew'])
            ->groupBy('invoice_id', 'rel_id');
        $query = DB::query()->fromSub($amounts, 'line_amounts')
            ->join('host as h', 'h.id', '=', 'line_amounts.rel_id')
            ->leftJoin('products as p', 'p.id', '=', 'h.productid')
            ->select('line_amounts.invoice_id', 'h.id as host_id', 'p.id as product_id', 'line_amounts.total')
            ->orderByDesc('h.id');
        if ($supplierProducts !== null) {
            $query->whereIn('h.productid', clone $supplierProducts);
        }

        $hosts = [];
        foreach ($query->get() as $host) {
            $hosts[$host->invoice_id][$host->host_id] = $host;
        }

        return $hosts;
    }

    private function upgradeHosts(array $orderIds, ?Builder $supplierProducts): array
    {
        if ($orderIds === []) {
            return [[], []];
        }

        // A host created by the order keeps every legacy upgrade link on that host.
        $orderHosts = DB::table('host as h')->whereIntegerInRaw('h.orderid', $orderIds)
            ->leftJoin('upgrades as u', 'u.relid', '=', 'h.id')
            ->select('h.orderid as order_id', 'h.id as host_id', 'u.id as upgrade_id')
            ->union(DB::table('upgrades')->whereIntegerInRaw('order_id', $orderIds)
                ->select('order_id', 'relid as host_id', 'id as upgrade_id'));
        $query = DB::query()->fromSub($orderHosts, 'order_hosts')
            ->join('host as h', 'h.id', '=', 'order_hosts.host_id')
            ->leftJoin('products as p', 'p.id', '=', 'h.productid');
        if ($supplierProducts !== null) {
            $query->whereIn('h.productid', clone $supplierProducts);
        }

        $hosts = [];
        foreach ((clone $query)->select('order_hosts.order_id', 'order_hosts.host_id', 'order_hosts.upgrade_id', 'p.id as product_id')
            ->orderByDesc('h.id')->orderBy('order_hosts.upgrade_id')->get() as $host) {
            $hosts[$host->order_id][] = $host;
        }

        $upgradeIds = $query->select('order_hosts.upgrade_id')->whereNotNull('order_hosts.upgrade_id')->distinct();
        // Upgrade line items may span several invoices. Group by the unique upgrade ID.
        $amounts = DB::table('invoice_items as item')
            ->joinSub($upgradeIds, 'matched_upgrades', 'matched_upgrades.upgrade_id', '=', 'item.rel_id')
            ->where('item.type', 'upgrade')->select('item.rel_id')->selectRaw('SUM(amount) AS total')
            ->groupBy('item.rel_id')->pluck('total', 'rel_id')->all();

        return [$hosts, $amounts];
    }

    private function productRates(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $rates = [];
        $groups = DB::table('sale_products as sale')->whereIntegerInRaw('sale.pid', $productIds)
            ->leftJoin('sales_product_groups as rate', 'rate.id', '=', 'sale.gid')
            ->select('sale.pid', 'sale.gid', 'rate.bates', 'rate.renew_bates', 'rate.upgrade_bates', 'rate.is_renew', 'rate.updategrade')
            ->orderBy('sale.gid')->get();
        foreach ($groups as $group) {
            // Preserve the legacy DISTINCT rate projection for duplicate group links.
            $key = serialize([$group->bates, $group->renew_bates, $group->upgrade_bates, $group->is_renew, $group->updategrade]);
            $rates[$group->pid][$key] = $group;
        }

        return $rates;
    }

    private function amounts(array $lines, array $invoiceHosts, array $upgradeAmounts, array $rates, string|int|float $refund, float $ladderRate, bool $legacyRefund): array
    {
        $base = $ladder = 0;
        $refundRate = $regularRefundRate = $upgradeRefundRate = 0;
        $lastIsUpgrade = false;
        foreach ($lines as $line) {
            $upgradeId = $line->upgrade_id ?? null;
            foreach ($rates[$line->product_id] ?? [null] as $rate) {
                $regularRate = ($rate->bates ?? 0) / 100;
                $upgradeRate = ($rate->upgrade_bates ?? 0) / 100;
                $lastIsUpgrade = $upgradeId && ($rate->updategrade ?? 0) == 1;
                $amount = $lastIsUpgrade ? ($upgradeAmounts[$upgradeId] ?? 0) : 0;
                if (!$upgradeId) {
                    $amount = $invoiceHosts[$line->host_id]->total ?? 0;
                }
                $lineRate = $lastIsUpgrade ? $upgradeRate : $regularRate;
                $base = bcadd($base, bcmul($lineRate, $amount, 4), 4);
                if ($ladderRate != 0) {
                    $ladder = bcadd($ladder, bcmul($ladderRate, $amount, 4), 4);
                }
                if ($lineRate != 0) {
                    $refundRate = $lineRate;
                }
                if ($regularRate != 0) {
                    $regularRefundRate = $regularRate;
                }
                if ($upgradeRate != 0) {
                    $upgradeRefundRate = $upgradeRate;
                }
            }
        }

        // The ordinary order endpoint chooses a single refund rate type from the last line.
        if ($legacyRefund) {
            $refundRate = $lastIsUpgrade ? $upgradeRefundRate : $regularRefundRate;
        }

        return [
            max(0, round(bcsub($base, bcmul($refundRate, $refund, 4), 4), 2)),
            max(0, round(bcsub($ladder, bcmul($ladderRate, $refund, 4), 4), 2)),
        ];
    }
}
