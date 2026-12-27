<?php

namespace App\Services\Cart;

enum CheckoutChannel
{
    case Home;
    case OpenApi;

    public function errorStatus(): int
    {
        return $this === self::Home ? 406 : 400;
    }

    public function error(string $key, array $arguments = [], ?int $status = null): array
    {
        return ['status' => $status ?? $this->errorStatus(), 'msg' => $this->message($key, $arguments)];
    }

    public function message(string $key, array $arguments = []): string
    {
        if ($this === self::OpenApi) {
            return match ($key) {
                'forbidden' => 'This account is not allowed to place orders',
                'client_missing' => 'Client does not exist',
                'resource_unavailable' => 'Resource pool product is temporarily unavailable',
                'product_missing' => 'Product does not exist',
                'client_limit' => 'Exceeds the amount customers can buy',
                'certification' => 'The product you purchased requires real-name authentication, please complete the real-name authentication before purchasing',
                'phone' => 'The product you purchased needs to be bound with a mobile phone number, please bind the mobile phone number before purchasing',
                'payment' => 'Wrong payment method',
                'currency' => 'Currency is not configured',
                'cycle' => 'Cycle is error',
                'id' => 'ID is Error',
                'trial_limit' => 'The product you purchased exceeds the trial quantity limit, please re-select this product cycle',
                'invoice' => 'Bill generation failed',
                default => $key,
            };
        }

        return match ($key) {
            'forbidden' => '当前账号无权下单',
            'client_missing' => '用户不存在',
            'resource_unavailable' => '资源池商品暂不可购买，请联系管理员',
            'product_missing' => '商品不存在',
            'client_limit' => lang('CART_SETTLE_CLIENT_COUNT_ERROR', $arguments),
            'certification' => lang('CART_SETTLE_PRO_FLAG_ERROR', $arguments),
            'phone' => lang('CART_SETTLE_PRO_PHONE_ERROR', $arguments),
            'payment' => lang('PAY_TYPE_ERROR'),
            'currency' => '货币未配置',
            'cycle' => lang('CART_SETTLE_PRO_BILL_ERROR'),
            'id' => lang('ID_ERROR'),
            'trial_limit' => lang('CART_ONTRIAL_NUM', $arguments),
            'invoice' => lang('CART_SETTLE_INCOICES_ERROR'),
            default => $key,
        };
    }

    public function inputError(string $message): array
    {
        if ($this === self::Home) {
            $message = match ($message) {
                'Cart cannot be empty' => lang('CART_SETTLE_CART_ERROR'),
                'Cart has changed. Refresh and try again.' => '购物车已变更，请刷新后重试',
                'No selected cart product is available' => '购物车没有可结算的选中商品',
                'Cart product data is invalid' => '购物车商品数据无效',
                'Product configuration is invalid' => lang('CART_ADDTOSHOP_VERIFY_CONFIG_ARRAY'),
                'Product quantity must be a positive integer' => '商品数量必须是正整数',
                default => $message,
            };
        }
        return ['status' => $this->errorStatus(), 'msg' => $message];
    }

    public function stockError(string $productName): string
    {
        return $this === self::Home
            ? "产品{$productName}库存不足"
            : "Item '{$productName}' is out of stock";
    }

    public function existingHost(int|string $hostId): array
    {
        return ['status' => 1001, 'msg' => $this === self::Home ? lang('BUY_SUCCESS') : 'Successful purchase',
            'data' => ['hostid' => [$hostId]]];
    }

    public function success(array $order, int|float|string $total, string $url, bool $downstream): array
    {
        $result = $this === self::Home ? [] : ['msg' => 'Successful purchase'];
        if ($total == 0) {
            $result['status'] = 1001;
            if ($this === self::Home) {
                $result['msg'] = lang('BUY_SUCCESS');
            }
            $result['data']['hostid'] = array_column($order['hosts'], 'hid');
            $result['data']['url'] = $url;
        } else {
            $result['status'] = 200;
            if ($this === self::Home) {
                $result['msg'] = lang('CART_SETTLE_INCOICES_OK');
            }
            $result['data']['invoiceid'] = $order['invoice_id'];
            if ($downstream) {
                $result['data']['hostid'] = array_column($order['hosts'], 'hid');
            }
        }
        return $result;
    }
}
