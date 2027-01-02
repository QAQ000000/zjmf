<?php

namespace App\Services\Billing\Core;

final class CreditInvoiceDisplay
{
    private const TYPES = [
        'renew' => '续费', 'product' => '产品', 'recharge' => '充值',
        'setup' => '初装费', 'upgrade' => '产品升降级', 'credit_limit' => '信用额',
    ];

    /** withAttr applies these in order. Keep the numeric fields intact until payment is resolved. */
    public static function attributes(array $gateways, bool $allowUnknownType = false): array
    {
        return [
            'payment' => static fn ($value, $row) => self::payment($value, $row, $gateways),
            'paid_time' => static fn ($value, $row) => in_array($row['status'], ['Unpaid', 'Cancelled']) ? '' : $value,
            'subtotal' => static fn ($value, $row) => $row['prefix'].$value.$row['suffix'],
            'type' => static fn ($value) => $allowUnknownType ? (self::TYPES[$value] ?? '') : self::TYPES[$value],
        ];
    }

    private static function payment(mixed $value, array $row, array $gateways): ?string
    {
        $prefix = '';
        if ($row['status'] == 'Paid') {
            if ($row['use_credit_limit'] == 1) {
                return '信用额';
            }
            if ($row['sub'] == $row['credit']) {
                return '余额支付';
            }
            if ($row['sub'] > $row['credit'] && $row['credit'] > 0) {
                $prefix = '部分余额支付+';
            }
        }
        foreach ($gateways as $gateway) {
            if ($gateway['name'] == $value) {
                return $prefix.$gateway['title'];
            }
        }

        return null;
    }
}
