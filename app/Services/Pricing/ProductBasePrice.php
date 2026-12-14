<?php

namespace App\Services\Pricing;

final class ProductBasePrice
{
    public static function forCycle(array $prices, string $cycle): array
    {
        if ($cycle === 'free') {
            return ['cycle' => 0, 'setup' => 0];
        }

        return self::fromColumns($prices, config('price_type')[$cycle] ?? []);
    }

    public static function fromColumns(array $prices, array $columns): array
    {
        return [
            'cycle' => $prices[$columns[0] ?? ''] ?? 0,
            'setup' => self::setupFee($prices[$columns[1] ?? ''] ?? null),
        ];
    }

    public static function configured(array $prices, string $cycle, bool $requireSetup = true): bool
    {
        $columns = config('price_type')[$cycle] ?? [];
        if (!is_array($columns) || !isset($columns[0], $columns[1])) {
            return false;
        }
        $amount = $prices[$columns[0]] ?? null;

        return is_numeric($amount) && $amount >= 0 && (!$requireSetup || is_numeric($prices[$columns[1]] ?? null));
    }

    public static function setupFee(mixed $value): int|float|string
    {
        return is_numeric($value) && $value >= 0 ? $value : 0;
    }
}
