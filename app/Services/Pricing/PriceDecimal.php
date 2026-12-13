<?php

namespace App\Services\Pricing;

final class PriceDecimal
{
    public static function normalize(int|float|string $value): string
    {
        $decimal = trim((string) $value);
        if (stripos($decimal, 'e') === false) {
            return $decimal;
        }

        [$coefficient, $exponent] = preg_split('/e/i', $decimal);
        $exponent = (int) $exponent;
        $scale = max(0, strlen(explode('.', $coefficient, 2)[1] ?? '') - $exponent);

        return $exponent < 0
            ? bcdiv($coefficient, bcpow('10', (string) -$exponent, 0), $scale)
            : bcmul($coefficient, bcpow('10', (string) $exponent, 0), $scale);
    }

    public static function percent(int|float|string $amount, int|float|string $percent, int $scale = 2): string
    {
        return bcdiv(bcmul(self::normalize($amount), self::normalize($percent), $scale + 2), '100', $scale);
    }

    public static function clamp(int|float|string $amount, int|float|string $maximum, int $scale = 2): string
    {
        $decimal = self::normalize($amount);
        $maximum = self::normalize($maximum);
        $value = bccomp($decimal, $maximum, $scale) > 0 ? $maximum : $decimal;

        return bccomp($value, '0', $scale) > 0 ? bcadd($value, '0', $scale) : bcadd('0', '0', $scale);
    }
}
