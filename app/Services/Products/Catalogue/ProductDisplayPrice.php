<?php

namespace App\Services\Products\Catalogue;

use App\Services\Logic\Cart;
use App\Services\Logic\ProductDisplayCycle;
use App\Services\Pricing\CustomerPriceMultiplier;
use App\Services\Pricing\PriceDecimal;
use App\Services\Pricing\PricePercentageAllocation;
use App\Services\Pricing\ProductBasePrice;

final class ProductDisplayPrice
{
    public static function forProduct(Cart $cart, array $catalogue, array $product, int $currency, int $uid, ?string &$eligible = null): array
    {
        $payType = (array) json_decode((string) $product['pay_type'], true);
        $prices = $catalogue['products'][$product['id']] ?? [];
        $type = $payType['pay_type'] ?? '';
        $display = match ($type) {
            'free' => self::cycle($prices, 'free'),
            'onetime', 'hour', 'day' => self::cycle($prices, $type),
            'recurring' => (self::prefersAnnual($product, $payType, $prices) ? self::cycle($prices, 'annually') : null)
                ?? ProductDisplayCycle::select($prices, includeShortCycles: true),
            default => null,
        };
        $percent = CustomerPriceMultiplier::forProduct($product, $uid);
        $trial = ['ontrial' => 0];
        if (!empty($payType['pay_ontrial_status']) && is_numeric($prices['ontrial'] ?? null)) {
            $trialActive = $prices['ontrial'] >= 0;
            $trialSetup = ProductBasePrice::setupFee($prices['ontrialfee'] ?? null);
            $trialAmounts = $trialActive && $percent != 100 ? PricePercentageAllocation::apply([
                ['cycle' => $prices['ontrial'], 'setup' => $trialSetup, 'eligible' => true],
            ], $percent)[0] : ['cycle' => $prices['ontrial'], 'setup' => $trialSetup];
            $trial += [
                'ontrial_cycle' => $payType['pay_ontrial_cycle'] ?? 0,
                'ontrial_cycle_type' => ($payType['pay_ontrial_cycle_type'] ?? '') ?: 'day',
                'ontrial_price' => $trialAmounts['cycle'],
                'ontrial_setup_fee' => $trialAmounts['setup'],
            ];
            $trial['ontrial'] = 1;
        }
        if ($display === null) {
            $eligible = '0.00';

            $display = ['product_price' => '0.00', 'setup_fee' => 0, 'billingcycle' => '',
                'billingcycle_zh' => lang($prices && $type === 'recurring' ? 'PRICE_CONFIG_ERROR' : 'PRICE_NO_CONFIG')];
        } else {
            $display['setup_fee'] = ProductBasePrice::setupFee($display['setup_fee']);
            $amounts = self::amounts($cart, $catalogue, $product['id'], $currency, $display['billingcycle'],
                $display['product_price'], $display['setup_fee'], $percent);
            $eligible = $amounts['eligible'];
            $display['product_price'] = $amounts['total'];
            // Legacy list and detail responses expose the product's own setup fee.
            $display['setup_fee'] = $percent == 100 ? $display['setup_fee'] : $amounts['base_setup'];
        }

        return $trial['ontrial'] ? $display + $trial : $trial + $display;
    }

    public static function amounts(Cart $cart, array $catalogue, int $product, int $currency, string $cycle,
        int|float|string $base, int|float|string $setup, int|float|string $percent): array
    {
        $parts = [
            ['cycle' => $base, 'setup' => $setup, 'eligible' => true],
            ...$cart->catalogueDefaultConfigParts($catalogue, $product, $currency, $cycle),
        ];
        $scaled = PricePercentageAllocation::apply(array_map(static fn ($part) => array_replace($part, ['eligible' => true]), $parts), $percent);
        $total = $eligible = $setup = $configuration = '0.00';
        foreach ($scaled as $key => $part) {
            $partTotal = bcadd($part['cycle'], $part['setup'], 2);
            $total = bcadd($total, $partTotal, 2);
            $setup = bcadd($setup, $part['setup'], 2);
            if ($key !== 0) {
                $configuration = bcadd($configuration, $partTotal, 2);
            }
            if ($parts[$key]['eligible']) {
                $eligible = bcadd($eligible, $partTotal, 2);
            }
        }

        return ['total' => $total, 'setup' => $setup, 'base_setup' => $scaled[0]['setup'],
            'configuration' => $configuration, 'eligible' => $eligible];
    }

    public static function discount(string $total, string $eligible, array|false $rule): array
    {
        if (!$rule || !is_numeric($rule['bates'] ?? null)) {
            return ['bates' => 0, 'sale_price' => 0];
        }
        if ($rule['type'] == 1) {
            $percent = PriceDecimal::clamp($rule['bates'], 100, 8);
            $eligiblePayable = PriceDecimal::percent($eligible, $percent);
            $sale = bcadd(bcsub($total, $eligible, 2), $eligiblePayable, 2);
            $bates = bcsub($total, PriceDecimal::percent($total, $percent), 2);
        } elseif ($rule['type'] == 2) {
            $bates = $rule['bates'];
            $reduction = PriceDecimal::clamp($bates, $eligible, 8);
            $sale = bcsub($total, $reduction, 2);
        } else {
            return ['bates' => 0, 'sale_price' => 0];
        }

        return ['bates' => $bates, 'sale_price' => $sale < 0 ? 0 : $sale];
    }

    public static function prefersAnnual(array $product, array $payType, array $prices): bool
    {
        return ($payType['pay_type'] ?? null) === 'recurring' && ($prices['annually'] ?? -1) > 0
            && isset(config('developer_app_product_type')[$product['type'] ?? '']);
    }

    private static function cycle(array $prices, string $cycle): ?array
    {
        if ($cycle !== 'free' && !ProductBasePrice::configured($prices, $cycle, requireSetup: false)) {
            return null;
        }

        $base = ProductBasePrice::forCycle($prices, $cycle);

        return ['product_price' => $base['cycle'], 'setup_fee' => $base['setup'],
            'billingcycle' => $cycle, 'billingcycle_zh' => lang(strtoupper($cycle))];
    }
}
