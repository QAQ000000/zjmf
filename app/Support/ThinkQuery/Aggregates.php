<?php

namespace App\Support\ThinkQuery;

use Closure;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class Aggregates
{
    public function __construct(private readonly QueryContext $context) {}

    public function count(string $field = '*'): int
    {
        // Count grouped rows in SQL, keeping explicit projections for GROUP BY / HAVING aliases.
        if (!empty($this->context->query()->groups)) {
            $grouped = clone $this->context->query();
            if ($grouped->unions === null && !$grouped->distinct
                && ($grouped->columns === null || $grouped->columns === ['*'])) {
                $grouped->select(DB::raw('1'));
            }

            return $grouped->getCountForPagination();
        }

        return (int) $this->context->query()->count($field === '*' ? '*' : $this->context->wrapCol($field));
    }
    public function sum(string $field): float|int
    {
        return $this->context->query()->sum($this->context->wrapCol($field));
    }
    public function min(string $field): mixed
    {
        return $this->context->query()->min($this->context->wrapCol($field));
    }
    public function max(string $field): mixed
    {
        return $this->context->query()->max($this->context->wrapCol($field));
    }
    public function avg(string $field): mixed
    {
        return $this->context->query()->avg($this->context->wrapCol($field));
    }
}
