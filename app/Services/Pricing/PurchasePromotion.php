<?php

namespace App\Services\Pricing;

final class PurchasePromotion
{
    /** @return array{first: string, recurring: string} */
    public static function reductions(array $promo, string $first, string $recurring, string $setup, string $eligibleCycle, string $eligibleSetup): array
    {
        $value = PriceDecimal::normalize($promo['value']);
        if (bccomp($value, '0', 8) < 0) {
            $value = '0';
        }
        [$firstReduction, $recurringReduction] = match ($promo['type']) {
            'percent' => self::percentageReductions($value, $eligibleCycle, $eligibleSetup),
            'fixed' => [$value, $value],
            'override' => [bcsub($first, $value, 2), bcsub($recurring, $value, 2)],
            'free' => [$setup, '0.00'],
            default => ['0.00', '0.00'],
        };

        return [
            'first' => PriceDecimal::clamp($firstReduction, $first),
            'recurring' => PriceDecimal::clamp($recurringReduction, $recurring),
        ];
    }

    private static function percentageReductions(string $value, string $cycle, string $setup): array
    {
        $reduction = bcsub('100', PriceDecimal::clamp($value, '100', 8), 8);

        return [PriceDecimal::percent(bcadd($cycle, $setup, 2), $reduction), PriceDecimal::percent($cycle, $reduction)];
    }
}
