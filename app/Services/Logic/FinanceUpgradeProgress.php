<?php

namespace App\Services\Logic;

use Closure;

final class FinanceUpgradeProgress
{
    public function __construct(private array $state, private readonly Closure $persist) {}

    public static function snapshot(array $host, ?array $target, ?array $options = null): array
    {
        $payload = ['hid' => (int) $host['dcimid']];
        if ($target === null) {
            $payload['configoption'] = $options ?? Host::upstreamUpgradeOptions((int) $host['id']);
        } else {
            $payload['pid'] = (int) ($target['upstream_pid'] ?? 0) ?: (int) ($target['resource_pid'] ?? 0);
            $payload['billingcycle'] = $host['billingcycle'];
        }

        return ['binding' => self::binding($host), 'payload' => $payload, 'stage' => 'planned'];
    }

    private static function binding(array $host): array
    {
        return HostUpstreamBinding::identity($host) + ['uid' => (int) $host['uid'], 'productid' => (int) $host['productid']];
    }

    public function matches(array $host): bool
    {
        return ($this->state['binding'] ?? null) === self::binding($host);
    }

    public function start(array $host, array $payload): ?array
    {
        $payload['hid'] = (int) $payload['hid'];
        if (! $this->matches($host) || ($this->state['payload'] ?? null) !== $payload) {
            return $this->review('升降级绑定或目标配置已变更');
        }
        if (($this->state['stage'] ?? null) === 'planned') {
            return null;
        }

        return $this->inspect($host, true);
    }

    public function creating(array $host): bool
    {
        if (! $this->current($host)) {
            return false;
        }
        $this->save('creating');

        return true;
    }

    public function ordered(array $host, array $checkout): array
    {
        $order = ClientHostDetails::positiveId($checkout['data']['orderid'] ?? null);
        $invoice = ClientHostDetails::positiveId($checkout['data']['invoiceid'] ?? null);
        $accepted = in_array($checkout['status'], [1001, '1001'], true) && empty($checkout['uncertain']) && ! isset($checkout['http_code'])
            && in_array($checkout['data']['paid'] ?? 1, [1, '1'], true);
        $canPay = $order && $invoice && in_array($checkout['status'], [200, '200'], true)
            && empty($checkout['uncertain']) && ! isset($checkout['http_code']);
        $this->save($canPay ? 'invoice_ready' : ($accepted ? 'accepted' : 'review'), [
            'order_id' => $order, 'invoice_id' => $invoice,
        ]);

        return $canPay ? $this->pay($host) : $this->inspect($host, false);
    }

    private function pay(array $host): array
    {
        if (! $this->current($host)) {
            return $this->review('原实例绑定已变化');
        }
        $this->save('paying');
        $invoice = $this->state['invoice_id'];
        $payment = ['invoiceid' => $invoice, 'use_credit' => 1];
        if (isset($this->state['payload']['configoption'])) {
            $payment['enough'] = 1;
        }
        $result = HostDriverDispatcher::remote($host, '/apply_credit', $payment);
        if (empty($result['uncertain']) && ! isset($result['http_code']) && empty($result['data']['processing'])
            && ClientHostDetails::positiveId($result['data']['invoiceid'] ?? $invoice) === $invoice) {
            if (in_array($result['status'], [1001, '1001'], true) && ($result['data']['PayStatus'] ?? 'Paid') === 'Paid'
                && in_array($result['data']['paid'] ?? 1, [1, '1'], true)) {
                $this->save('accepted');
            } elseif (in_array($result['status'], [400, '400', 200, '200'], true) && ! isset($result['data']['PayStatus'])
                && (str_starts_with($result['msg'], '余额不足') || $result['msg'] === '当前余额小于等于0,不可使用余额')) {
                $this->save('payment_rejected');

                return ['status' => 400, 'msg' => '上游余额不足，补款后可重试原升降级账单'];
            }
        }

        return $this->inspect($host, false);
    }

    private function inspect(array $host, bool $retry): array
    {
        $order = ClientHostDetails::positiveId($this->state['order_id'] ?? null);
        $invoice = ClientHostDetails::positiveId($this->state['invoice_id'] ?? null);
        if (! $order || ! $this->current($host)) {
            return $this->review('原升降级订单或绑定无法确认');
        }
        $result = HostDriverDispatcher::remote($host, '/upgrade/order_status', ['orderid' => $order], 30, 'GET');
        $data = $result['data'] ?? [];
        if (! HostDriverDispatcher::succeeded($result) || ClientHostDetails::positiveId($data['order_id'] ?? null) !== $order
            || ClientHostDetails::positiveId($data['host_id'] ?? null) !== (int) $host['dcimid']
            || ($invoice && ClientHostDetails::positiveId($data['invoice_id'] ?? null) !== $invoice)) {
            // Older providers without the query route still acknowledge a synchronous checkout/payment.
            if (($result['http_code'] ?? null) === 404 && $this->state['stage'] === 'accepted') {
                return ['status' => 200, 'msg' => '上游已确认升降级'];
            }

            return $this->review('上游升降级订单与原记录无法核对');
        }
        $state = $data['state'] ?? '';
        $payment = $data['payment_state'] ?? '';
        if ($state === 'completed' && $payment === 'paid' && $this->current($host)) {
            $this->save('delivered');

            return ['status' => 200, 'msg' => '上游升降级已完成'];
        }
        if ($retry && $invoice && $state === 'pending' && $payment === 'unpaid'
            && in_array($this->state['stage'], ['payment_rejected', 'invoice_ready'], true)) {
            $bill = HostDriverDispatcher::remote($host, '/get_invoices_detail', ['id' => $invoice], 30, 'GET');
            $detail = $bill['data']['detail'] ?? [];
            if (HostDriverDispatcher::succeeded($bill) && ClientHostDetails::positiveId($detail['id'] ?? null) === $invoice
                && ($detail['status'] ?? '') === 'Unpaid') {
                return $this->pay($host);
            }
        }
        if ($state === 'pending' && $payment === 'paid') {
            $this->save('awaiting_delivery');

            return ['status' => 409, 'msg' => '上游已收款，等待升降级交付'];
        }

        return $this->review($state === 'failed' ? '上游升降级执行失败' : '上游升降级支付结果未确认');
    }

    private function current(array $host): bool
    {
        $current = HostUpstreamBinding::forHost((int) $host['id']);

        return $current && $this->matches($current);
    }

    private function save(string $stage, array $fields = []): void
    {
        $this->state = ['stage' => $stage] + $fields + $this->state;
        ($this->persist)($this->state);
    }

    private function review(string $message): array
    {
        return ['status' => 409, 'msg' => $message.'，请人工核对原单'];
    }
}
