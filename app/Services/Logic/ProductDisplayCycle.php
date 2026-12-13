<?php

namespace App\Services\Logic;

final class ProductDisplayCycle
{
    private const SHORT_CYCLES = [
        'hour' => ['hsetupfee', 'HOUR'],
        'day' => ['dsetupfee', 'DAY'],
    ];

    private const MONTHLY_AND_LONGER = [
        'monthly' => ['msetupfee', 'MONTHLY'],
        'quarterly' => ['qsetupfee', 'QUARTERLY'],
        'semiannually' => ['ssetupfee', 'SEMIANNUALLY'],
        'annually' => ['asetupfee', 'ANNUALLY'],
        'biennially' => ['bsetupfee', 'BIENNIALLY'],
        'triennially' => ['tsetupfee', 'TRIENNIALLY'],
        'fourly' => ['foursetupfee', 'FOURLY'],
        'fively' => ['fivesetupfee', 'FIVELY'],
        'sixly' => ['sixsetupfee', 'SIXLY'],
        'sevenly' => ['sevensetupfee', 'SEVENLY'],
        'eightly' => ['eightsetupfee', 'EIGHTLY'],
        'ninely' => ['ninesetupfee', 'NINELY'],
        'tenly' => ['tensetupfee', 'TENLY'],
    ];

    public static function select(array $pricing, bool $includeShortCycles): ?array
    {
        $cycles = $includeShortCycles ? self::SHORT_CYCLES + self::MONTHLY_AND_LONGER : self::MONTHLY_AND_LONGER;
        foreach ($cycles as $cycle => [$setupFee, $label]) {
            if (is_numeric($pricing[$cycle] ?? null) && $pricing[$cycle] >= 0) {
                return [
                    'product_price' => $pricing[$cycle],
                    'setup_fee' => $pricing[$setupFee] ?? 0,
                    'billingcycle' => $cycle,
                    'billingcycle_zh' => lang($label),
                ];
            }
        }

        return null;
    }
}
