<?php

namespace App\Services\Cart;

use App\Models\Product;
use App\Services\Logic\ConfigOptions;
use App\Support\ThinkDbBridge;

final class CheckoutProductQuote
{
    public function __construct(private CheckoutLinePricing $pricing)
    {
    }

    public function quote(int $pid, mixed $cycle, mixed $configuration, int $uid, int $currencyId): array
    {
        if (!is_array($configuration)) {
            return ['error' => 'configuration'];
        }
        if ($pid <= 0 || $currencyId <= 0) {
            return ['error' => 'product'];
        }
        $product = ThinkDbBridge::name('products')->where('id', $pid)->find();
        if (!$product) {
            return ['error' => 'product'];
        }

        if ($cycle === '' || $cycle === null) {
            $cycle = (new Product())->getProductCycle($pid, $currencyId)[0]['billingcycle'] ?? '';
        }
        if (!is_string($cycle)) {
            return ['error' => 'cycle'];
        }
        $prices = $cycle === 'free' ? [] : (ThinkDbBridge::name('pricing')->where('relid', $pid)
            ->where('type', 'product')->where('currency', $currencyId)->find() ?? []);
        $payType = json_decode((string) $product['pay_type'], true);
        if (!is_array($payType) || !Product::isPurchaseCycleAvailable($payType, $prices, $cycle)) {
            return ['error' => 'cycle'];
        }
        foreach ($configuration as $value) {
            if ($value !== null && !is_scalar($value)) {
                return ['error' => 'configuration'];
            }
        }
        $options = (new ConfigOptions())->filterConfigOptions($pid, $configuration);
        $result = $this->pricing->calculate($product, $prices, $cycle, $currencyId, $uid, $options);
        foreach ($result['options'] as $option) {
            if ($cycle !== 'free' && !judgeQuantity($option['type']) && !$option['has_price']) {
                return ['error' => 'configuration'];
            }
        }

        return ['product' => $product, 'cycle' => $cycle, 'price' => $result];
    }

    public function productFields(array $quote, int $quantity): array
    {
        ['product' => $product, 'cycle' => $cycle, 'price' => $price] = $quote;
        $payType = json_decode((string) $product['pay_type'], true) ?? [];
        $base = $price['base'];
        $rule = $price['rule'];
        $priceDifference = bcsub($price['total'], $price['sale_total'], 2);
        $child = [];
        foreach ($price['options'] as $option) {
            if (!$option['hidden'] && $option['sub_id']) {
                $child[] = $this->optionFields($option);
            }
        }

        return [
            'product_name' => $product['name'], 'billingcycle' => $cycle,
            'billingcycle_zh' => config('billing_cycle')[$cycle] ?? '',
            'product_setup_fee' => $base['setup'], 'product_price' => $base['cycle'],
            'pay_day_cycle' => $payType['pay_day_cycle'] ?? null, 'pay_hour_cycle' => $payType['pay_hour_cycle'] ?? null,
            'pay_ontrial_cycle' => $payType['pay_ontrial_cycle'] ?? null,
            'pay_ontrial_cycle_type' => ($payType['pay_ontrial_cycle_type'] ?? '') ?: 'day',
            'stock_control' => $product['stock_control'], 'qty' => $product['qty'], 'child' => $child,
            'product_sale_setup_fee' => $base['sale_setup'], 'product_sale_price' => $base['sale_cycle'],
            'setupfee_total' => bcmul($price['setup'], $quantity, 2), 'total' => bcmul($price['total'], $quantity, 2),
            'signal_setupfee' => $price['setup'], 'signal_price' => $price['cycle'],
            'sale_setupfee_total' => $rule ? bcmul($price['sale_setup'], $quantity, 2) : 0.0,
            'sale_price' => $rule ? bcmul($price['sale_cycle'], $quantity, 2) : 0.0,
            'sale_signal_price' => $rule ? $price['sale_cycle'] : 0.0,
            'bates' => !$rule ? 0.0 : ($rule['type'] == 2 ? $rule['bates'] : bcmul($priceDifference, $quantity, 2)),
            'type' => $rule,
        ];
    }

    private function optionFields(array $option): array
    {
        $sub = explode('|', $option['sub_name'], 2);
        $name = explode('|', $option['option_name'], 2);
        $display = ($sub[1] ?? '') ?: $sub[0];
        $fields = [
            'hidden' => $option['hidden'], 'option_name' => ($name[1] ?? '') ?: $name[0],
            'option_type' => $option['type'], 'suboption_name' => $display,
            'suboption_setup_fee' => $option['setup'], 'suboption_price' => $option['cycle'],
            'suboption_price_total' => bcadd($option['setup'], $option['cycle'], 2),
            'suboption_sale_setup_fee' => $option['sale_setup'], 'suboption_sale_price' => $option['sale_cycle'],
            'suboption_sale_price_total' => bcadd($option['sale_setup'], $option['sale_cycle'], 2),
        ];
        if (judgeQuantity($option['type'])) {
            $fields['qty'] = $option['quantity'].$option['unit'];

            return $fields;
        }
        $fields['sub_name'] = $display;
        $parts = explode('^', $display);
        if (!empty($parts[1])) {
            $fields['suboption_name'] = implode(' ', $parts);
            if ($option['type'] == 12) {
                $fields['icon_flag'] = trim($parts[0]);
                $fields['sub_name'] = $parts[1];
            } elseif ($option['type'] == 5) {
                $icons = ['windows' => 1, 'centos' => 2, 'ubuntu' => 3, 'debian' => 4, 'esxi' => 5, 'xenserver' => 6, 'freebsd' => 7, 'fedora' => 8];
                $fields['icon_os'] = $icons[strtolower($parts[0])] ?? 9;
                $fields['sub_name'] = $parts[1];
            }
        }

        return $fields;
    }
}
