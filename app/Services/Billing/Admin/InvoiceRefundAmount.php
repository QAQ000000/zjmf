<?php

namespace App\Services\Billing\Admin;

final class InvoiceRefundAmount
{
    public static function parse(mixed $amount, bool $allowFullRefund = false): ?string
    {
        if ($allowFullRefund && ($amount === null || $amount === '')) {
            return '0.00';
        }
        if (!is_string($amount) && !is_int($amount) && !is_float($amount)) {
            return null;
        }
        // JSON floating-point underflow is indistinguishable from 0.0 after decoding.
        if (is_float($amount) && $amount == 0.0) {
            return null;
        }

        $amount = is_float($amount) ? json_encode($amount) : trim((string) $amount);
        if ($amount === false || strlen($amount) > 64 || !preg_match('/\A[+-]?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)\z/', $amount)) {
            return null;
        }
        if (!preg_match('/[1-9]/', $amount)) {
            return $allowFullRefund ? '0.00' : null;
        }
        if (bccomp($amount, '0.01', 2) < 0) {
            return null;
        }

        $rounded = bcround($amount, 2);
        return bccomp($rounded, '99999999.99', 2) <= 0 ? $rounded : null;
    }
}
