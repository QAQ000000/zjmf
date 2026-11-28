<?php

namespace App\Services\Logic;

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
