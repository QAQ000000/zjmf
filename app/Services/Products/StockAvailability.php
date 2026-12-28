<?php

namespace App\Services\Products;

use Illuminate\Support\Facades\DB;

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

    /** Called within checkout's transaction so either both limits are reserved or neither is. */
    public static function reserve(array $product, int $quantity, bool $allowHidden = false): bool
    {
        $finance = ($product['api_type'] ?? '') === 'zjmf_api';
        if (!$allowHidden && $finance && !empty($product['hidden'])) {
            return false;
        }
        $limits = [];
        $query = DB::table('products')->where('id', $product['id']);
        if (!empty($product['stock_control'])) {
            $query->where('stock_control', 1)->where('qty', '>=', $quantity);
            $limits['qty'] = $quantity;
        }
        if (self::supplierQuantity($product) !== null) {
            $query->where('api_type', 'zjmf_api')->where('upstream_stock_control', 1)->where('upstream_qty', '>=', $quantity);
            $limits['upstream_qty'] = $quantity;
        }

        return !$limits || $query->decrementEach($limits) === 1;
    }
}
