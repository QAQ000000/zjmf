<?php

namespace App\Services\Logic;

use App\Services\Pricing\PriceDecimal;
use App\Support\ThinkDbBridge as Db;

final class UpstreamProductPricing
{
    public static function localCurrencies(): array
    {
        return Db::name('currencies')->field('id,code,rate,default')->order('id')->select()->toArray();
    }

    public static function import(
        int $relatedId,
        string $type,
        array $currencies,
        array $upstreamPrices,
        array $upstreamProduct,
        float $defaultRate,
        string $upstreamCurrency
    ): void {
        $pricesByCode = array_column($upstreamPrices, null, 'code');
        if (!$pricesByCode || !$currencies) {
            return;
        }

        $defaultCurrency = self::defaultCurrency($currencies);
        $fallbackPrice = self::fallbackPrice($pricesByCode, $upstreamCurrency, $defaultCurrency['code']);
        $localRates = array_column($currencies, 'rate', 'code');
        $defaultLocalRate = (float) $defaultCurrency['rate'] ?: 1;
        $sourceRate = (float) ($localRates[$fallbackPrice['code']] ?? 0);
        $fallbackRate = $defaultRate;
        if ($fallbackPrice['code'] === $defaultCurrency['code']) {
            $fallbackRate = 1;
        } elseif ($upstreamCurrency !== '' && $fallbackPrice['code'] !== $upstreamCurrency && $sourceRate > 0) {
            $fallbackRate = $defaultLocalRate / $sourceRate;
        }

        $upstreamMultiplier = 1;
        if (($upstreamProduct['api_type'] ?? '') === 'zjmf_api'
            && !empty($upstreamProduct['upstream_pid'])
            && ($upstreamProduct['upstream_price_type'] ?? '') === 'percent') {
            $upstreamMultiplier = (float) $upstreamProduct['upstream_price_value'] / 100;
        }

        foreach ($currencies as $currency) {
            $price = $pricesByCode[$currency['code']] ?? $fallbackPrice;
            $rate = $price['code'] === $currency['code']
                ? 1
                : $fallbackRate * (float) $currency['rate'] / $defaultLocalRate;
            $multiplier = $rate * $upstreamMultiplier;

            $row = ['type' => $type, 'relid' => $relatedId, 'currency' => $currency['id']];
            foreach (config('price_type') as [$amount, $setup]) {
                $upstreamAmount = $price[$amount] ?? -1;
                $row[$amount] = $upstreamAmount < 0 ? -1 : round($upstreamAmount * $multiplier, 2);
                $row[$setup] = round(($price[$setup] ?? 0) * $multiplier, 2);
            }
            Db::name('pricing')->insert($row);
        }
    }

    public static function limitCustomCycles(array $priceInput, array $upstreamPrices, string $upstreamCurrency = ''): array
    {
        $pricesByCode = array_column($upstreamPrices, null, 'code');
        $currencies = self::localCurrencies();
        if (!$pricesByCode || !$currencies) {
            return $priceInput;
        }

        $defaultCurrency = self::defaultCurrency($currencies);
        $fallbackPrice = self::fallbackPrice($pricesByCode, $upstreamCurrency, $defaultCurrency['code']);
        foreach ($currencies as $currency) {
            $currencyId = $currency['id'];
            if (!isset($priceInput[$currencyId])) {
                continue;
            }
            $upstreamPrice = $pricesByCode[$currency['code']] ?? $fallbackPrice;
            foreach (config('price_type') as [$amount, $setup]) {
                if (isset($upstreamPrice[$amount]) && $upstreamPrice[$amount] < 0) {
                    $priceInput[$currencyId][$amount] = -1;
                    $priceInput[$currencyId][$setup] = 0;
                }
            }
        }

        return $priceInput;
    }

    /** Use the same supplier currency as the exchange rate for both base and option prices. */
    public static function customCosts(array $detail, string $source, string $local, int|float|string $rate): array
    {
        $prices = array_column($detail['product_pricings'], null, 'code');
        $rows = [];
        if ($prices) {
            $base = self::fallbackPrice($prices, $source, $local);
            $source = $base['code'];
            $rows[] = $base;
        }
        foreach ($detail['config_groups'] as $group) {
            foreach ($group['options'] as $option) {
                foreach ($option['sub'] as $sub) {
                    $price = array_column($sub['pricings'], null, 'code')[$source] ?? null;
                    if ($price !== null) {
                        $rows[] = $price;
                    }
                }
            }
        }
        $factor = $source === $local ? '1' : PriceDecimal::normalize($rate);
        $costs = [];
        foreach (config('price_type') as $cycle => $fields) {
            $costs[$cycle] = bcround(bcmul(self::cycleTotal($rows, $fields), $factor, 8), 2);
        }

        return $costs;
    }

    public static function cycleTotal(array $rows, array $fields): string
    {
        $sum = '0';
        foreach ($rows as $row) {
            foreach ($fields as $field) {
                $amount = PriceDecimal::normalize($row[$field]);
                if (bccomp($amount, '0', 6) > 0) {
                    $sum = bcadd($sum, $amount, 6);
                }
            }
        }

        return $sum;
    }

    private static function defaultCurrency(array $currencies): array
    {
        foreach ($currencies as $currency) {
            if ($currency['default']) {
                return $currency;
            }
        }
        return $currencies[0];
    }

    private static function fallbackPrice(array $pricesByCode, string $upstreamCurrency, string $localCurrency): array
    {
        return $pricesByCode[$upstreamCurrency] ?? $pricesByCode[$localCurrency] ?? reset($pricesByCode);
    }
}
