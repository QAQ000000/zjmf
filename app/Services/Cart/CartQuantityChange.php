<?php

namespace App\Services\Cart;

use App\Services\Products\StockAvailability;
use App\Support\ThinkDbBridge;

final class CartQuantityChange
{
    public static function apply(array $cart, mixed $position, mixed $quantity): array
    {
        if (!is_numeric($position)) {
            return ['status' => 'error', 'msg' => '未传入产品所在购物车位置编号或传入参数有误'];
        }
        $quantity = CheckoutCartInput::quantity($quantity);
        if (!$quantity) {
            return ['status' => 'error', 'msg' => '未传入数量或传入数量有误'];
        }
        $position = (int) $position;
        $pid = $cart['products'][$position]['pid'] ?? 0;
        $product = $pid ? ThinkDbBridge::name('products')
            ->field('api_type,stock_control,qty,upstream_stock_control,upstream_qty,allow_qty')
            ->where('id', $pid)->find() : null;
        if (!$product) {
            return ['status' => 'error', 'msg' => '产品不存在'];
        }
        if (empty($product['allow_qty']) && $quantity !== 1) {
            return ['status' => 'error', 'msg' => '该产品购买数量只能为1'];
        }
        if ($quantity > (StockAvailability::quantity($product) ?? PHP_INT_MAX)) {
            return ['status' => 'error', 'msg' => '产品库存数量不足'];
        }
        $cart['products'][$position]['qty'] = $quantity;

        return ['status' => 'success', 'msg' => '修改产品数量成功', 'cart' => $cart];
    }
}
