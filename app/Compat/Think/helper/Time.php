<?php

namespace think\helper;

class Time
{
    public static function today(): array
    {
        return [strtotime('today'), strtotime('tomorrow') - 1];
    }

    public static function yesterday(): array
    {
        return [strtotime('yesterday'), strtotime('today') - 1];
    }

    public static function week(): array
    {
        $start = strtotime('monday this week');
        return [$start, $start + 7 * 86400 - 1];
    }

    public static function lastWeek(): array
    {
        $start = strtotime('monday last week');
        return [$start, $start + 7 * 86400 - 1];
    }

    public static function month(): array
    {
        $start = strtotime(date('Y-m-01'));
        return [$start, strtotime(date('Y-m-01') . ' +1 month') - 1];
    }

    public static function lastMonth(): array
    {
        $start = strtotime(date('Y-m-01') . ' -1 month');
        return [$start, strtotime(date('Y-m-01')) - 1];
    }

    public static function year(): array
    {
        $start = strtotime(date('Y-01-01'));
        return [$start, strtotime(date('Y-01-01') . ' +1 year') - 1];
    }

    public static function lastYear(): array
    {
        $start = strtotime(date('Y-01-01') . ' -1 year');
        return [$start, strtotime(date('Y-01-01')) - 1];
    }
}
