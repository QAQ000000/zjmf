<?php

namespace App\Services\Logic;

final class HostPackageChange
{
    public function dispatch(array $host, bool $isConfig, array $payload, ?string $resourcePercent, ?FinanceUpgradeProgress $progress = null): array
    {
        if ($progress && ($result = $progress->start($host, $payload)) !== null) {
            return $result;
        }
        $quotePath = $isConfig ? '/upgrade/upgrade_config_post' : '/upgrade/upgrade_product_post';
        $checkoutPath = $isConfig ? '/upgrade/checkout_config_upgrade' : '/upgrade/checkout_upgrade_product';

        $quote = HostDriverDispatcher::remote($host, $quotePath, $payload);
        if (!in_array($quote['status'], [200, '200'], true)) {
            return ['status' => 400, 'msg' => $quote['msg'] ?: '上游升降级报价失败'];
        }

        if ($resourcePercent !== null) {
            $payload['resource_percent_value'] = $resourcePercent;
        }
        if ($progress && !$progress->creating($host)) {
            return ['status' => 409, 'msg' => '升降级绑定已变更'];
        }
        $checkout = HostDriverDispatcher::remote($host, $checkoutPath, $payload);
        if ($progress) {
            return $progress->ordered($host, $checkout);
        }
        $supplierOrder = $host['api_type'] === 'resource' ? self::positiveId($checkout['data']['orderid'] ?? null) : null;
        if (in_array($checkout['status'], [1001, '1001'], true)) {
            return ['status' => 200, 'msg' => $checkout['msg'], 'supplier_order_id' => $supplierOrder];
        }
        if (!in_array($checkout['status'], [200, '200'], true)) {
            return ['status' => 400, 'msg' => $checkout['msg'] ?: '上游升降级结算失败'];
        }

        $invoice = self::positiveId($checkout['data']['invoiceid'] ?? null);
        if ($invoice === null) {
            return ['status' => 400, 'msg' => '上游升降级账单响应无效'];
        }
        $payment = ['invoiceid' => $invoice, 'use_credit' => 1];
        if ($isConfig) {
            $payment['enough'] = 1;
        }
        $paid = HostDriverDispatcher::remote($host, '/apply_credit', $payment);

        return [
            'status' => in_array($paid['status'], [1001, '1001'], true) ? 200 : 400,
            'msg' => $paid['msg'],
            'supplier_order_id' => $supplierOrder,
        ];
    }

    public function resourceOrderAmount(array $host, array $supplierOrders): mixed
    {
        $response = HostDriverDispatcher::remote($host, '/host/upgradehost', ['ids' => $supplierOrders], 30, 'GET');

        return in_array($response['status'], [200, '200'], true) ? ($response['data']['order_amount'] ?? null) : null;
    }

    private static function positiveId(mixed $value): ?int
    {
        if (!is_int($value) && !is_string($value)) {
            return null;
        }

        return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    }
}
