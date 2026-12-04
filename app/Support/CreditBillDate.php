<?php

namespace App\Support;

final class CreditBillDate
{
    public static function next(mixed $generationDay, int $day, int $year, int $month): string
    {
        if ($day < $generationDay) {
            $days = date('t', strtotime($year.'-'.$month));
            $dueDay = $days < $generationDay ? $days : $generationDay;
            if ($day < $dueDay) {
                return $month.'-'.$dueDay;
            }
        }

        // The legacy display uses month 13 after December.
        if ($month === 12) {
            $year++;
        }
        $month++;
        $days = date('t', strtotime($year.'-'.$month));

        return $month.'-'.($days < $generationDay ? $days : $generationDay);
    }
}
