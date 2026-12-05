<?php

namespace App\Support\ThinkQuery;

use Illuminate\Database\Query\Builder;

final class Pagination
{
    public static function limit(int|string $offset, ?int $length, ?int &$tpOffset, ?int &$tpLimit): void
    {
        if (is_string($offset) && str_contains($offset, ',')) {
            [$off, $len] = array_map('intval', explode(',', $offset, 2));
            $tpOffset = $off;
            $tpLimit = $len;
            return;
        }

        if ($length !== null) {
            $tpOffset = (int) $offset;
            $tpLimit = (int) $length;
        } else {
            $tpLimit = (int) $offset;
        }

        return;
    }
    public static function page(int|string|null $page, int|string|null $listRows, ?int &$tpPage, ?int &$tpPageRows): void
    {
        $page ??= 1;
        if (is_string($page) && str_contains($page, ',')) {
            [$p, $rows] = array_map('intval', explode(',', $page, 2));
            $tpPage = max(1, $p);
            $tpPageRows = max(1, $rows);
        } else {
            $tpPage = max(1, (int) $page);
            if ($listRows !== null) {
                $tpPageRows = max(1, (int) $listRows);
            }
        }
        return;
    }
    public static function apply(Builder $query, ?int $tpPage, ?int $tpPageRows, ?int $tpLimit, ?int $tpOffset): void
    {
        if ($tpPage !== null) {
            $rows = $tpPageRows ?? $tpLimit ?? 10;
            $query->offset(($tpPage - 1) * $rows)->limit($rows);
        } else {
            if ($tpOffset !== null) {
                $query->offset($tpOffset);
            }
            if ($tpLimit !== null) {
                $query->limit($tpLimit);
            }
        }
    }
}
