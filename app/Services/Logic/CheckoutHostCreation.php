<?php

namespace App\Services\Logic;

use Closure;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class CheckoutHostCreation
{
    public const CURRENT_ORDER_STATUSES = ['Pending', 'Active', 'Completed'];

    private const ORDER = 'checkout_order_id';
    private const WAITING = 'waiting';
    private const STARTED = 'started';
    private const FINANCE_RETRY = 'finance_retry';
    private const UNKNOWN = 'unknown';
    private const COMPLETED = 'completed';
    private const VERIFY = '开通结果待核对，请核对原模块或供应商的实例和订单记录';

    public function __construct(private readonly RunMap $tasks) {}

    public static function invoiceItems(array $item, array $product, int $invoiceId, int $dueTime): array
    {
        if (!$invoiceId || ($item['domainstatus'] ?? 'Pending') !== 'Pending'
            || $item['billingcycle'] !== 'free' || $product['auto_setup'] !== 'payment') {
            return $item['invoices_items'] ?? [];
        }
        $description = $product['name'].'（免费）';

        return [[
            'uid' => $item['uid'], 'type' => 'host', 'amount' => 0, 'payment' => $item['payment'],
            'description' => $description, 'description2' => $description, 'due_time' => $dueTime,
        ]];
    }

    public function prepare(int $hostId, int $orderId, string $ip, bool $isAdmin = false): array
    {
        $host = HostUpstreamBinding::forHost($hostId);
        $payload = ['hid' => $hostId, 'ip' => $ip];
        if ($isAdmin) {
            $payload['is_admin'] = true;
        }
        if (!$host || (int) $host['orderid'] !== $orderId) {
            throw new RuntimeException('订单开通记录与主机不一致');
        }
        // The resource pool has its own pending-host recovery in HostInventory.
        if ($host['api_type'] === ProductEditSupplier::RESOURCE) {
            return $payload;
        }
        $this->ensureTask($host, $orderId, $ip, $isAdmin);

        return $payload + [self::ORDER => $orderId];
    }

    public static function orderId(array $payload): int
    {
        return (int) ($payload[self::ORDER] ?? 0);
    }

    public static function freeHostEligible(int $hostId, ?int $invoiceId = null): bool
    {
        $order = DB::table('host as h')->join('orders as o', 'o.id', '=', 'h.orderid')
            ->join('products as p', 'p.id', '=', 'h.productid')
            ->where('h.id', $hostId)->where('h.billingcycle', 'free')->where('h.domainstatus', 'Pending')
            ->whereColumn('o.uid', 'h.uid')->where('o.delete_time', 0)->whereIn('o.status', self::CURRENT_ORDER_STATUSES)
            ->first(['o.invoiceid', 'o.uid', 'p.auto_setup']);
        if (!$order) {
            return false;
        }
        // Resource inventory can retry a lost order-time or invoice-less dispatch.
        if ($invoiceId === null && ($order->auto_setup === 'order' || !$order->invoiceid)) {
            return in_array($order->auto_setup, ['order', 'payment'], true);
        }
        return $order->auto_setup === 'payment' && ($invoiceId === null || (int) $order->invoiceid === $invoiceId)
            && DB::table('invoices as i')->join('invoice_items as t', 't.invoice_id', '=', 'i.id')
                ->where('i.id', $order->invoiceid)->where('i.uid', $order->uid)->where('i.status', 'Paid')
                ->where('i.delete_time', 0)->where('i.is_delete', 0)->where('t.delete_time', 0)
                ->where('t.uid', $order->uid)->where('t.type', 'host')->where('t.rel_id', $hostId)->where('t.amount', 0)->exists();
    }

    /** Reserve only the next dispatch. The consumer claims execution under the host lock. */
    public function claimWaiting(object $task, int $cutoff): ?array
    {
        $params = json_decode((string) $task->active_type_param, true);
        $orderId = $params[self::ORDER] ?? null;
        $hostId = (int) $task->host_id;
        if (!is_int($orderId) || $orderId <= 0 || ($params['state'] ?? null) !== self::WAITING
            || ($params[0] ?? null) !== $hostId || !is_string($params[1] ?? null)) {
            return null;
        }
        $host = HostUpstreamBinding::forHost($hostId);
        if (!$host || (int) $host['orderid'] !== $orderId || $host['domainstatus'] !== 'Pending'
            || (int) $host['dcimid'] !== 0 || $host['api_type'] === ProductEditSupplier::RESOURCE
            || !$this->matchesHost($task, $host) || !$this->orderIsCurrent($orderId, (int) $host['uid'])
            || !HostDriverDispatcher::supports($host, 'create')) {
            return null;
        }

        $claimed = DB::table('run_maping')->where('id', $task->id)->where('status', 0)
            ->where('active_type_param', $task->active_type_param)->where('last_execute_time', '<=', $cutoff)
            ->update(['last_execute_time' => now()->timestamp]);

        if ($claimed !== 1) {
            return null;
        }
        $payload = ['hid' => $hostId, 'ip' => $params[1], self::ORDER => $orderId];

        return ($params['is_admin'] ?? false) === true ? $payload + ['is_admin' => true] : $payload;
    }

    public function dispatchFailed(array $payload, string $message): void
    {
        $orderId = self::orderId($payload);
        if ($orderId <= 0) {
            return;
        }

        try {
            $task = $this->tasks->checkoutCreation((int) $payload['hid'], $orderId);
            if ($task && $this->state($task) === self::WAITING) {
                $this->update($task, ['description' => $this->description($task, $message)]);
            }
        } catch (Throwable $error) {
            report($error);
        }
    }

    /** Runs inside the existing host creation lock. */
    public function execute(int $hostId, int $orderId, string $ip, array $host, Closure $create, bool $adminRetry = false): array
    {
        $task = $this->tasks->checkoutCreation($hostId, $orderId);
        if (!$task) {
            return ['status' => 409, 'msg' => self::VERIFY];
        }
        if (!$host || (int) $host['orderid'] !== $orderId || !$this->matchesHost($task, $host)
            || !$this->orderIsCurrent($orderId, (int) $host['uid'])) {
            return $this->blocked($task, '订单或实例已变更，无法重发开通');
        }

        if ($this->state($task) === self::COMPLETED || $host['domainstatus'] === 'Active') {
            $this->transition($task, self::COMPLETED, '开通成功');
            return ['status' => 200, 'msg' => '实例已开通'];
        }
        $finance = $host['api_type'] === ProductEditSupplier::ZJMF_API;
        $retry = $finance && $adminRetry && $this->state($task) === self::FINANCE_RETRY;
        if ($this->state($task) !== self::WAITING && !$retry) {
            return $this->blocked($task, self::VERIFY);
        }
        if ($host['domainstatus'] !== 'Pending' || (!$retry && (int) $host['dcimid'] !== 0)) {
            return $this->blocked($task, '实例状态或分配已变更，请核对后处理');
        }
        if (!HostDriverDispatcher::supports($host, 'create')) {
            return $this->blocked($task, '模块暂不支持开通，请核对配置');
        }

        // Persist the claim even if the worker dies or loses its cache lock during the call.
        if (!$this->transition($task, self::STARTED, self::VERIFY)) {
            return ['status' => 409, 'msg' => self::VERIFY];
        }
        try {
            $result = $create();
            // Only an explicit admin retry may reconcile an existing supplier order.
            if ($finance && !HostDriverDispatcher::succeeded($result)) {
                $this->transition($task, self::FINANCE_RETRY, $result['msg'] ?? self::VERIFY);
                return $result;
            }
        } catch (Throwable $error) {
            report($error);
            $result = ['status' => 406, 'msg' => ''];
        }
        if (HostDriverDispatcher::succeeded($result)) {
            $this->transition($task, self::COMPLETED, !empty($result['pending']) ? $result['msg'] : '开通成功');
            return $result;
        }

        $detail = (string) ($result['msg'] ?? '');
        $this->transition($task, self::UNKNOWN, self::VERIFY.($detail === '' ? '' : '。'.$detail));
        return ['status' => 409, 'msg' => self::VERIFY];
    }

    public function recordActivation(array $host): bool
    {
        $orderId = (int) $host['orderid'];
        if ($orderId <= 0) {
            return false;
        }
        $task = $this->tasks->checkoutCreation((int) $host['id'], $orderId);
        if (!$task || !$this->matchesHost($task, HostUpstreamBinding::apply($host))) {
            return false;
        }
        $this->transition($task, self::COMPLETED, '开通成功');

        return true;
    }

    private function ensureTask(array $host, int $orderId, string $ip, bool $isAdmin): object
    {
        $hostId = (int) $host['id'];
        return DB::transaction(function () use ($host, $hostId, $orderId, $ip, $isAdmin): object {
            DB::table('host')->where('id', $hostId)->lockForUpdate()->first(['id']);
            $task = $this->tasks->checkoutCreation($hostId, $orderId);
            if ($task !== null) {
                return $task;
            }
            if (!$this->tasks->saveMap([
                'host_id' => $hostId,
                'description' => "订单 #{$orderId} 主机 #{$hostId} 等待开通执行",
                'active_type_param' => [self::ORDER => $orderId, 'state' => self::WAITING, 'product_id' => (int) $host['productid'],
                    'driver' => $host['api_type'], 'supplier' => (int) $host['zjmf_api_id'], 'pid' => (int) $host['upstream_pid'],
                    0 => $hostId, 1 => $ip] + ($isAdmin ? ['is_admin' => true] : []),
            ], 0, 300, 1)) {
                throw new RuntimeException('开通任务保存失败，请重试');
            }

            return $this->tasks->checkoutCreation($hostId, $orderId);
        });
    }

    private function orderIsCurrent(int $orderId, int $userId): bool
    {
        return DB::table('orders')->join('clients', 'clients.id', '=', 'orders.uid')
            ->where('orders.id', $orderId)->where('orders.uid', $userId)->where('orders.delete_time', 0)
            ->whereIn('orders.status', self::CURRENT_ORDER_STATUSES)->exists();
    }

    private function matchesHost(object $task, array $host): bool
    {
        $params = json_decode($task->active_type_param, true);
        return (int) $task->user_id === (int) $host['uid'] && ($params['product_id'] ?? null) === (int) $host['productid']
            && ($params['driver'] ?? ProductEditSupplier::NORMAL) === $host['api_type']
            && (!isset($params['supplier']) || ($params['supplier'] === (int) $host['zjmf_api_id']
                && ($params['pid'] ?? null) === (int) $host['upstream_pid']));
    }

    private function state(object $task): string
    {
        $state = json_decode($task->active_type_param, true)['state'] ?? null;
        return is_string($state) ? $state : self::UNKNOWN;
    }

    private function blocked(?object $task, string $message): array
    {
        if ($task && $this->state($task) === self::WAITING) {
            $this->update($task, ['description' => $this->description($task, $message)]);
        }
        return ['status' => 409, 'msg' => $message];
    }

    private function transition(object $task, string $state, string $message): bool
    {
        $params = json_decode($task->active_type_param, true);
        $params['state'] = $state;
        $values = [
            'active_type_param' => json_encode($params, JSON_THROW_ON_ERROR),
            'status' => $state === self::COMPLETED ? 1 : 0,
            'description' => $this->description($task, $message),
        ];
        if (!$this->update($task, $values)) {
            return false;
        }
        $task->active_type_param = $values['active_type_param'];
        return true;
    }

    private function update(object $task, array $values): bool
    {
        return DB::table('run_maping')->where('id', $task->id)->where('active_type_param', $task->active_type_param)
            ->update($values + ['last_execute_time' => time()]) === 1;
    }

    private function description(object $task, string $message): string
    {
        $orderId = self::orderId(json_decode($task->active_type_param, true));
        return mb_substr("订单 #{$orderId} 主机 #{$task->host_id} {$message}", 0, 320);
    }
}
