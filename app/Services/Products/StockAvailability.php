<?php

namespace App\Services\Products;

final class StockAvailability
{
    public static function quantity(array $product): ?int
    {
        $local = empty($product['stock_control']) ? null : max(0, (int) $product['qty']);
        $upstream = self::supplierQuantity($product);

        return $local === null ? $upstream : ($upstream === null ? $local : min($local, $upstream));
    }

    public static function supplierQuantity(array $product): ?int
    {
        if (($product['api_type'] ?? null) !== 'zjmf_api' || empty($product['upstream_stock_control'])) {
            return null;
        }

        return max(0, (int) $product['upstream_qty']);
    }
}
