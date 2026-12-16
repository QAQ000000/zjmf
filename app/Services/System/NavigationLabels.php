<?php

namespace App\Services\System;

use Illuminate\Support\Facades\Lang;

final class NavigationLabels
{
    private const LOCALES = [
        'chinese' => 'chinese', 'english' => 'english', 'chinese_tw' => 'chinese_tw',
        'CN' => 'chinese', 'HK' => 'chinese_tw', 'US' => 'english',
        'zh-cn' => 'chinese', 'zh-hk' => 'chinese_tw', 'en-us' => 'english',
    ];

    public static function creditHistory(): array
    {
        return self::labels('credit_history');
    }

    public static function resources(): array
    {
        return self::labels('resources');
    }

    private static function labels(string $key): array
    {
        $labels = [];
        foreach (self::LOCALES as $alias => $locale) {
            $labels[$alias] = Lang::get('navigation.'.$key, [], $locale);
        }
        return $labels;
    }
}
