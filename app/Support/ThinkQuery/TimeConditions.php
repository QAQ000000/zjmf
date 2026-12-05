<?php

namespace App\Support\ThinkQuery;

use App\Support\ThinkQueryBuilder;
use Closure;
use InvalidArgumentException;

final class TimeConditions
{
    public function __construct(private readonly QueryContext $context) {}

    public function whereBetweenTime(string $field, int|string $startTime, int|string|null $endTime = null): ThinkQueryBuilder
    {
        $start = is_numeric($startTime) ? (int) $startTime : $this->context->strtotime((string) $startTime);
        $end = $endTime === null
            ? ($start + 86399)
            : (is_numeric($endTime) ? (int) $endTime : $this->context->strtotime((string) $endTime));
        $this->context->query()->whereBetween($this->context->wrapCol($field), [$start, $end]);
        return $this->context->wrapper;
    }
    public function whereTime(string $field, string|array $op, mixed $range = null): ThinkQueryBuilder
    {
        // TP5 允许两种调用形态：
        //   whereTime('create_time', 'today')            -> 单值，默认 >
        //   whereTime('create_time', 'between', [s, e])  -> 区间
        //   whereTime('create_time', [s, e])             -> 区间（省略 op）
        if (is_array($op)) {
            $range = $op;
            $op = 'between';
        }

        $op = strtolower(trim($op));

        if ($op === 'between' || $op === 'not between') {
            $bounds = is_array($range) ? array_values($range) : [$range];
            if (count($bounds) < 2) {
                return $this->context->wrapper;
            }
            $from = $this->context->normalizeTimeBound($bounds[0]);
            $to = $this->context->normalizeTimeBound($bounds[1]);
            $method = $op === 'between' ? 'whereBetween' : 'whereNotBetween';
            $this->context->query()->{$method}($this->context->wrapCol($field), [$from, $to]);
            return $this->context->wrapper;
        }

        if ($range === null) {
            $range = $op;
            $op = '>';
        }

        if (is_array($range)) {
            // 兜底：区间但没给 between 关键字
            $bounds = array_values($range);
            if (count($bounds) >= 2) {
                $this->context->query()->whereBetween($this->context->wrapCol($field), [
                    $this->context->normalizeTimeBound($bounds[0]),
                    $this->context->normalizeTimeBound($bounds[1]),
                ]);
            }
            return $this->context->wrapper;
        }

        $op = match ($op) {
            'gt', '>' => '>',
            'egt', '>=', '>=' => '>=',
            'lt', '<' => '<',
            'elt', '<=', '<=' => '<=',
            '=', 'eq' => '=',
            default => $op,
        };

        $this->context->query()->where($this->context->wrapCol($field), $op, $this->context->normalizeTimeBound($range));
        return $this->context->wrapper;
    }
}
