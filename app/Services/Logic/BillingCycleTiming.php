<?php

namespace App\Services\Logic;

use App\Services\Cart\CheckoutCartInput;

final class BillingCycleTiming
{
    public static function isShort(string $cycle): bool
    {
        return in_array($cycle, ['hour', 'day', 'ontrial'], true);
    }

    /** @return array{number: int, unit: string}|null */
    public static function forProduct(array $payType, string $cycle): ?array
    {
        if (!self::isShort($cycle)) {
            return ['number' => 0, 'unit' => 'day'];
        }

        return self::shortCycle($cycle, $payType["pay_{$cycle}_cycle"] ?? null, $payType['pay_ontrial_cycle_type'] ?? null);
    }

    /** @return array{number: int, unit: string}|null */
    public static function shortCycle(string $cycle, mixed $number, mixed $trialUnit): ?array
    {
        $number = CheckoutCartInput::positiveInteger($number);
        $unit = $cycle === 'ontrial' ? $trialUnit : $cycle;
        if ($unit === null || $unit === '') {
            $unit = 'day';
        }
        if (!$number || !in_array($unit, ['hour', 'day'], true)) {
            return null;
        }

        return ['number' => $number, 'unit' => $unit];
    }
}
