<?php

namespace App\Services\Pricing;

final class CustomerDiscount
{
    public static function apply(array $parts, array|false|null $rule): array
    {
        return match ((int) ($rule['type'] ?? 0)) {
            1 => PricePercentageAllocation::apply($parts, PriceDecimal::clamp($rule['bates'], '100', 8)),
            2 => PriceFixedAllocation::apply($parts, $rule['bates']),
            default => $parts,
        };
    }
}
