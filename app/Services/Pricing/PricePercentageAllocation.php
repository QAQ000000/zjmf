<?php

namespace App\Services\Pricing;

final class PricePercentageAllocation
{
    /**
     * Allocate a percentage among eligible price components in their given order.
     * Recurring prices are allocated first so the setup fee cannot affect renewal pricing.
     *
     * @param array<array{cycle: int|float|string, setup: int|float|string, eligible: bool}> $parts
     * @return array<array{cycle: string, setup: string}>
     */
    public static function apply(array $parts, int|float|string $percent): array
    {
        $eligible = $allocated = '0.00';
        $payable = [];
        foreach (['cycle', 'setup'] as $component) {
            foreach ($parts as $key => $part) {
                $amount = PriceDecimal::normalize($part[$component]);
                if (!$part['eligible']) {
                    $payable[$key][$component] = bcadd($amount, '0', 2);
                    continue;
                }
                $eligible = bcadd($eligible, $amount, 8);
                $newAllocation = PriceDecimal::percent($eligible, $percent);
                $payable[$key][$component] = bcsub($newAllocation, $allocated, 2);
                $allocated = $newAllocation;
            }
        }

        return $payable;
    }
}
