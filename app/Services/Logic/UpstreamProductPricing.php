<?php

namespace App\Services\Logic;

use App\Services\Pricing\CustomOptionMargins;
use App\Services\Pricing\PriceDecimal;
use App\Support\ThinkDbBridge as Db;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB as Database;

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

    public static function localOptionPrices(int $pid, int $currency): array
    {
        // A visible choice without a price row is offered at zero by checkout.
        return Database::table('product_config_links as link')
            ->join('product_config_options as opt', 'opt.gid', '=', 'link.gid')
            ->join('product_config_options_sub as sub', 'sub.config_id', '=', 'opt.id')
            ->leftJoin('pricing as price', static function (JoinClause $join) use ($currency) {
                $join->on('price.relid', '=', 'sub.id')->where('price.type', 'configoptions')->where('price.currency', $currency);
            })
            ->where('link.pid', $pid)
            ->get(['price.*', 'sub.upstream_id as sub_id', 'sub.hidden as sub_hidden',
                'opt.upstream_id as option_id', 'opt.option_type', 'opt.hidden as option_hidden',
                'opt.qty_minimum as min_quantity', 'opt.qty_maximum as max_quantity', 'sub.qty_minimum', 'sub.qty_maximum'])
            ->map(static fn ($row) => (array) $row)->all();
    }

    /** Round the converted supplier total once, after choosing a purchasable configuration. */
    public static function customMargins(array $base, array $localRows, array $detail, string $source, string $local, int|float|string $rate): array
    {
        $prices = array_column($detail['product_pricings'], null, 'code');
        $product = $prices ? self::fallbackPrice($prices, $source, $local) : [];
        $source = $product['code'] ?? $source;
        $factor = $source === $local ? '1' : PriceDecimal::normalize($rate);
        $options = new CustomOptionMargins($localRows, $detail, $source, $factor);
        $margins = [];
        foreach (config('price_type') as $cycle => $fields) {
            [$price, $cost] = $options->minimum($cycle, $fields);
            $sale = bcadd(self::cycleTotal([$base], $fields), $price, 6);
            $cost = bcadd(self::cycleTotal([$product], $fields), $cost, 6);
            $margins[$cycle] = bcsub($sale, bcround(bcmul($cost, $factor, 8), 2), 2);
        }

        return $margins;
    }

    private static function cycleTotal(array $rows, array $fields): string
    {
        $sum = '0';
        foreach ($rows as $row) {
            foreach ($fields as $field) {
                $amount = PriceDecimal::normalize($row[$field] ?? 0);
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
