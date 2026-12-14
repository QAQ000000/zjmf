<?php

namespace App\Services\Pricing;

final class PurchaseOptionPrice
{
    public static function amounts(array $option, array $child, int|float|string|null $quantity, string $cycle, int $currency, ?array $tiers = null): array
    {
        if (!$child || !empty($option['hidden']) || $cycle === 'free') {
            return [0, 0];
        }
        if ($quantity !== null && judgeQuantityStage($option['option_type'])) {
            return quantityStagePrice($option['id'], $currency, $quantity, $cycle, 0, 0, $tiers);
        }
        if ($quantity !== null && $quantity <= 0) {
            return [0, 0];
        }
        $unit = $child['price_cycle'] ?? 0;
        $unit = is_numeric($unit) && $unit >= 0 ? $unit : 0;
        $recurring = $quantity === null ? $unit : bcmul(PriceDecimal::normalize($unit), PriceDecimal::normalize($quantity), 8);

        return [$recurring, ProductBasePrice::setupFee($child['price_setup'] ?? null)];
    }
}
