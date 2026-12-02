<?php

namespace App\Services\Orders;

use App\Services\Logic\AdminHostListing;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

final class AdminOrderHosts
{
    public function previewLimit(array $params): ?int
    {
        if (($params['hosts_mode'] ?? '') !== 'summary') {
            return null;
        }

        $limit = filter_var($params['hosts_preview_limit'] ?? 1, FILTER_VALIDATE_INT);

        return $limit === false ? 1 : max(1, min(20, $limit));
    }

    public function listing(array $orders, ?int $previewLimit, ?Builder $products = null, ?array $hostOwners = null): array
    {
        $orderIds = array_column(array_filter($orders, fn (array $order) => $this->specialName($order) === null), 'id');
        $result = [];

        if ($orderIds !== []) {
            if ($previewLimit === null) {
                $relation = $this->relations($orderIds, $products);
                $hosts = $this->projectHosts()
                    ->joinSub($relation, 'related', 'related.host_id', '=', 'h.id')
                    ->addSelect('related.order_id')->orderByDesc('h.id')->get();
                foreach ($hosts as $host) {
                    $orderId = $host->order_id;
                    unset($host->order_id);
                    $result[$orderId]['list'][] = (array) $host;
                }
            } else {
                $counts = $this->countRelations($orderIds, $products, $hostOwners)->groupBy('related.order_id')
                    ->select('related.order_id')->selectRaw('COUNT(*) AS host_count')->get()->pluck('host_count', 'order_id');
                $candidateQuery = null;
                foreach ($orderIds as $orderId) {
                    if (empty($counts[$orderId])) {
                        continue;
                    }
                    // MySQL 5.7 has no window functions. Only retrieve the top N from each indexed relation.
                    // A host outside both sets cannot be one of this order's top N unique hosts.
                    $candidates = $this->directHosts([$orderId], $products, $hostOwners)->orderByDesc('host_id')->limit($previewLimit)
                        ->union($this->upgradeHosts([$orderId], $products, $hostOwners)->distinct()->orderByDesc('host_id')->limit($previewLimit));
                    $candidateQuery = $candidateQuery === null
                        ? DB::query()->fromSub($candidates, 'candidates')->select('*')
                        : $candidateQuery->unionAll(DB::query()->fromSub($candidates, 'candidates')->select('*'));
                }
                $previews = [];
                $previewHostIds = [];
                if ($candidateQuery !== null) {
                    $candidates = DB::query()->fromSub($candidateQuery, 'previews')
                        ->orderBy('order_id')->orderByDesc('host_id')->get()->groupBy('order_id');
                    foreach ($candidates as $orderId => $group) {
                        $previews[$orderId] = $group->take($previewLimit)->pluck('host_id')->all();
                        array_push($previewHostIds, ...$previews[$orderId]);
                    }
                }
                $hosts = $previewHostIds === [] ? [] : $this->projectHosts($hostOwners)
                    ->whereIntegerInRaw('h.id', array_unique($previewHostIds))->get()->keyBy('hostid')->all();
                foreach ($counts as $orderId => $count) {
                    $result[$orderId]['count'] = (int) $count;
                    foreach ($previews[$orderId] ?? [] as $hostId) {
                        if (isset($hosts[$hostId])) {
                            $result[$orderId]['list'][] = (array) $hosts[$hostId];
                        }
                    }
                }
            }
        }

        foreach ($orders as $order) {
            $id = $order['id'];
            $hostList = $result[$id]['list'] ?? [];
            $placeholder = $this->specialHost($order, $previewLimit !== null);
            if ($placeholder !== null) {
                $result[$id] = ['list' => [$placeholder], 'count' => 1];
            } else {
                $result[$id] = [
                    'list' => $this->format($hostList, $order),
                    'count' => $result[$id]['count'] ?? count($hostList),
                ];
            }
        }

        return $result;
    }

    public function page(array $order, int $page, int $limit, ?Builder $products = null, ?array $hostOwners = null): array
    {
        $placeholder = $this->specialHost($order, true);
        if ($placeholder !== null) {
            return ['list' => $page === 1 ? [$placeholder] : [], 'count' => 1, 'page' => $page, 'limit' => $limit];
        }

        $orderIds = [$order['id']];
        $count = $this->countRelations($orderIds, $products, $hostOwners)->count();
        if (($page - 1) * $limit >= $count) {
            return ['list' => [], 'count' => $count, 'page' => $page, 'limit' => $limit];
        }

        $pageIds = $this->countRelations($orderIds, $products, $hostOwners)->select('related.host_id')
            ->orderByDesc('related.host_id')->forPage($page, $limit);
        $cancellation = AdminHostListing::latestCancellationId('h.id');
        $rows = $this->projectHosts($hostOwners)
            ->joinSub($pageIds, 'page_hosts', 'page_hosts.host_id', '=', 'h.id')->orderByDesc('h.id')
            ->leftJoin('cancel_requests as cancellation', static function (JoinClause $join) use ($cancellation): void {
                $join->where('cancellation.id', '=', $cancellation);
            })
            ->addSelect('cancellation.type as cancellation_type', 'cancellation.reason as cancellation_reason')
            ->get()->map(static fn ($row) => (array) $row)->all();

        return ['list' => $this->format($rows, $order), 'count' => $count, 'page' => $page, 'limit' => $limit];
    }

    private function countRelations(array $orderIds, ?Builder $products, ?array $hostOwners): Builder
    {
        return DB::query()->fromSub($this->relations($orderIds, $products, $hostOwners), 'related');
    }

    private function relations(array $orderIds, ?Builder $products, ?array $hostOwners = null): Builder
    {
        return $this->directHosts($orderIds, $products, $hostOwners)->union($this->upgradeHosts($orderIds, $products, $hostOwners));
    }

    private function directHosts(array $orderIds, ?Builder $products, ?array $hostOwners): Builder
    {
        $hosts = DB::table('host')->select('orderid as order_id', 'id as host_id')->whereIntegerInRaw('orderid', $orderIds);
        if ($products !== null) {
            $hosts->whereIn('productid', clone $products);
        }
        if ($hostOwners !== null) {
            $hosts->whereIntegerInRaw('uid', $hostOwners);
        }

        return $hosts;
    }

    private function upgradeHosts(array $orderIds, ?Builder $products, ?array $hostOwners): Builder
    {
        $hosts = DB::table('upgrades')->join('host as h', 'h.id', '=', 'upgrades.relid')
            ->select('upgrades.order_id as order_id', 'upgrades.relid as host_id')->whereIntegerInRaw('upgrades.order_id', $orderIds);
        if ($products !== null) {
            $hosts->whereIn('h.productid', clone $products);
        }
        if ($hostOwners !== null) {
            $hosts->whereIntegerInRaw('h.uid', $hostOwners);
        }

        return $hosts;
    }

    private function projectHosts(?array $hostOwners = null): Builder
    {
        $hosts = DB::table('host as h')->leftJoin('products as p', 'p.id', '=', 'h.productid')
            ->select('h.uid', 'h.initiative_renew', 'h.id as hostid')->selectRaw("'' AS invoice_type")
            ->addSelect('p.name', 'h.domain', 'h.dedicatedip',
                'h.billingcycle', 'h.firstpaymentamount', 'h.productid');
        if ($hostOwners !== null) {
            $hosts->whereIntegerInRaw('h.uid', $hostOwners);
        }

        return $hosts;
    }

    private function format(array $hosts, array $order): array
    {
        $billingCycles = config('billing_cycle');
        $invoiceType = $this->invoiceType($order) === 'upgrade' ? 'upgrade' : '';
        foreach ($hosts as &$host) {
            $host['billingcycle'] = $billingCycles[$host['billingcycle']] ?? $host['billingcycle'];
            $host['firstpaymentamount'] = $order['prefix'].$host['firstpaymentamount'].$order['suffix'];
            $host['invoice_type'] = $invoiceType;
            if (!empty($host['cancellation_type'])) {
                $host['cancel_list'] = [
                    'type' => $host['cancellation_type'] === 'Immediate' ? '立即停用' : '到期时停用',
                    'reason' => $host['cancellation_reason'],
                ];
            }
            unset($host['cancellation_type'], $host['cancellation_reason']);
        }
        unset($host);

        return $hosts;
    }

    private function invoiceType(array $order): ?string
    {
        return !empty($order['upid']) ? 'upgrade' : $order['type'];
    }

    private function specialName(array $order): ?string
    {
        return match ($this->invoiceType($order)) {
            'zjmf_flow_packet' => '流量包',
            'zjmf_reinstall_times' => '重装次数',
            default => null,
        };
    }

    private function specialHost(array $order, bool $linkFields): ?array
    {
        $name = $this->specialName($order);
        if ($name === null) {
            return null;
        }
        $row = [
            'hostid' => 0, 'name' => $name, 'firstpaymentamount' => $order['prefix'].$order['subtotal'].$order['suffix'],
            'billingcycle' => ' -',
        ];

        return $linkFields
            ? $row + ['uid' => $order['uid'], 'domain' => '', 'dedicatedip' => '', 'invoice_type' => '', 'initiative_renew' => 0]
            : $row;
    }
}
