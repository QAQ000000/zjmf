<?php

namespace App\Services\Cart;

use UnexpectedValueException;

final class UpstreamPurchaseConstraints
{
    public static function quota(mixed $response, string $field = 'qty'): ?int
    {
        $message = '上游购买限制响应异常，请稍后重试';
        $product = self::product($response, $message);
        // No per-client override is a valid response. Resource products expose
        // stock as qty, which must not become a per-client purchase limit.
        if ($product === [] || ($product['api_type'] ?? '') === 'resource') {
            return null;
        }
        $quantity = self::nonnegativeInteger($product[$field] ?? null);
        if ($quantity === null) {
            throw new UnexpectedValueException($message);
        }

        return $quantity;
    }

    public static function stock(mixed $response): array
    {
        $message = '上游库存响应异常，请稍后重试';
        $product = self::product($response, $message);
        foreach (['hidden', 'stock_control'] as $field) {
            if (!in_array($product[$field] ?? null, [0, 1, '0', '1', false, true], true)) {
                throw new UnexpectedValueException($message);
            }
            $product[$field] = (int) $product[$field];
        }
        if ($product['stock_control'] === 1) {
            $quantity = self::nonnegativeInteger($product['qty'] ?? null);
            if ($quantity === null) {
                throw new UnexpectedValueException($message);
            }
            $product['qty'] = $quantity;
        }

        return $product;
    }

    private static function product(mixed $response, string $message): array
    {
        if (!is_array($response) || !in_array($response['status'] ?? null, [200, '200'], true)
            || !is_array($response['data'] ?? null)
            || !is_array($response['data']['product'] ?? null)) {
            throw new UnexpectedValueException($message);
        }

        return $response['data']['product'];
    }

    private static function nonnegativeInteger(mixed $value): ?int
    {
        if (!is_int($value) && !is_string($value)) {
            return null;
        }
        $integer = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

        return $integer === false ? null : $integer;
    }
}
