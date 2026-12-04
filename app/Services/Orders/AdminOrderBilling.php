<?php

namespace App\Services\Orders;

use App\Services\Cart\CheckoutCartInput;
use Illuminate\Support\Facades\DB;

final class AdminOrderBilling
{
    public static function currency(?array $client): ?array
    {
        $query = DB::table('currencies');
        if ($client === null) {
            $query->where('default', 1);
        } else {
            $currencyId = CheckoutCartInput::positiveInteger($client['currency'] ?? null);
            if (!$currencyId) {
                return null;
            }
            $query->where('id', $currencyId);
        }

        $row = $query->first();

        return $row ? array_intersect_key((array) $row, array_flip(['id', 'code', 'prefix', 'suffix', 'rate'])) : null;
    }

    public static function normalizeCycle(mixed $cycle): ?string
    {
        if ($cycle === 'one time') {
            return 'onetime';
        }

        return is_string($cycle) && isset(config('billing_cycle')[$cycle]) ? $cycle : null;
    }

    public static function payType(mixed $raw): ?array
    {
        $payType = is_string($raw) ? json_decode($raw, true) : $raw;
        if (!is_array($payType) || !in_array($payType['pay_type'] ?? null, ['free', 'onetime', 'recurring', 'hour', 'day'], true)) {
            return null;
        }

        return $payType;
    }

    public static function productPricing(int $pid, int $currencyId, array $payType): array
    {
        if ($payType['pay_type'] === 'free' && empty($payType['pay_ontrial_status'])) {
            return [];
        }

        return (array) DB::table('pricing')->where('type', 'product')
            ->where('relid', $pid)->where('currency', $currencyId)->first();
    }

    /** @return array{number: int, unit: string}|null */
    public static function cycleTiming(array $payType, string $cycle): ?array
    {
        if (!in_array($cycle, ['hour', 'day', 'ontrial'], true)) {
            return ['number' => 0, 'unit' => 'day'];
        }

        $number = CheckoutCartInput::positiveInteger($payType["pay_{$cycle}_cycle"] ?? null);
        $unit = $cycle;
        if ($cycle === 'ontrial') {
            $unit = $payType['pay_ontrial_cycle_type'] ?? 'day';
            if ($unit === '') {
                $unit = 'day';
            }
        }
        if (!$number || !in_array($unit, ['hour', 'day'], true)) {
            return null;
        }

        return ['number' => $number, 'unit' => $unit];
    }

    public static function isCycleAvailable(array $payType, array $pricing, string $cycle): bool
    {
        if (!self::supportsCycle($payType, $cycle) || self::cycleTiming($payType, $cycle) === null) {
            return false;
        }
        if ($cycle === 'free') {
            return true;
        }
        $columns = config('price_type')[$cycle] ?? [];
        if (!isset($columns[0], $columns[1])) {
            return false;
        }
        $price = $pricing[$columns[0]] ?? null;

        return is_numeric($price) && $price >= 0;
    }

    public static function supportsCycle(array $payType, string $cycle): bool
    {
        return match ($cycle) {
            'ontrial' => !empty($payType['pay_ontrial_status']) && is_array($payType['pay_ontrial_condition'] ?? []),
            'free', 'onetime' => $payType['pay_type'] === $cycle,
            default => $payType['pay_type'] === $cycle || $payType['pay_type'] === 'recurring',
        };
    }

    /** @return array<string, string> Available cycle codes and labels in display order. */
    public static function cycles(array $payType, array $pricing): array
    {
        $labels = config('billing_cycle');
        $trialLabel = $labels['ontrial'];
        unset($labels['ontrial']);
        $labels['ontrial'] = $trialLabel;

        return array_filter($labels, static fn (string $cycle): bool => self::isCycleAvailable($payType, $pricing, $cycle), ARRAY_FILTER_USE_KEY);
    }
}
