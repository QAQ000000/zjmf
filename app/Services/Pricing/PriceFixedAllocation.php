<?php

namespace App\Services\Pricing;

final class PriceFixedAllocation
{
    /**
     * Allocate a fixed reduction proportionally across eligible price components.
     *
     * @param array<array{cycle: string, setup: string, eligible: bool}> $parts
     * @return array<array{cycle: string, setup: string}>
     */
    public static function apply(array $parts, int|float|string $amount): array
    {
        $eligible = '0.00';
        foreach ($parts as $part) {
            if ($part['eligible']) {
                $eligible = bcadd($eligible, bcadd($part['cycle'], $part['setup'], 2), 2);
            }
        }
        $target = bcsub($eligible, PriceDecimal::clamp($amount, $eligible, 8), 2);
        $allocated = $eligibleSoFar = '0.00';
        $payable = [];
        foreach ($parts as $key => $part) {
            foreach (['cycle', 'setup'] as $component) {
                $sale = $part[$component];
                if ($part['eligible'] && $eligible > 0) {
                    $eligibleSoFar = bcadd($eligibleSoFar, $sale, 2);
                    $newAllocation = bcdiv(bcmul($eligibleSoFar, $target, 4), $eligible, 2);
                    $sale = bcsub($newAllocation, $allocated, 2);
                    $allocated = $newAllocation;
                }
                $payable[$key][$component] = $sale;
            }
        }

        return $payable;
    }
}
