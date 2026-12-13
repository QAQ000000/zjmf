<?php

namespace App\Services\Pricing;

final class CustomerPriceMultiplier
{
    public static function forProduct(array $product, int $uid): int|float|string
    {
        $percent = 100;
        $apiType = $product['api_type'] ?? '';
        if ($apiType === 'zjmf_api' && ($product['upstream_version'] ?? 0) > 0
            && ($product['upstream_price_type'] ?? '') === 'percent') {
            $percent = $product['upstream_price_value'] ?? 100;
        } elseif ($apiType === 'resource' && function_exists('resourceUserGradePercent')) {
            $percent = resourceUserGradePercent($uid, $product['id']);
        }

        return is_numeric($percent) && is_finite((float) $percent) && $percent >= 0 ? $percent : 100;
    }
}
