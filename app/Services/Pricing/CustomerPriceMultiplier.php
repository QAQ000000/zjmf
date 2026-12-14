<?php

namespace App\Services\Pricing;

final class CustomerPriceMultiplier
{
    public static function forProduct(array $product, int $uid): int|float|string
    {
        if (($product['api_type'] ?? '') === 'resource' && function_exists('resourceUserGradePercent')) {
            return self::validPercent(resourceUserGradePercent($uid, $product['id']));
        }

        return self::forCatalogue($product);
    }

    public static function forCatalogue(array $product): int|float|string
    {
        return ($product['api_type'] ?? '') === 'zjmf_api' && ($product['upstream_version'] ?? 0) > 0
            && ($product['upstream_price_type'] ?? '') === 'percent'
            ? self::validPercent($product['upstream_price_value'] ?? 100) : 100;
    }

    private static function validPercent(mixed $percent): int|float|string
    {
        return is_numeric($percent) && is_finite((float) $percent) && $percent >= 0 ? $percent : 100;
    }
}
