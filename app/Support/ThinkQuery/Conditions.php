<?php

namespace App\Support\ThinkQuery;

use App\Support\ThinkQueryBuilder;
use Closure;
use Illuminate\Database\Query\Builder;
use InvalidArgumentException;

final class Conditions
{
    public function __construct(private readonly QueryContext $context) {}

    public function where(mixed $field, mixed $op, mixed $condition, int $argumentCount): ThinkQueryBuilder
    {
        if ($field instanceof Closure) {
            $this->context->query()->where(function (Builder $sub) use ($field) {
                $wrapper = new \think\db\Query($this->context->table(), $sub);
                $field($wrapper);
            });
            return $this->context->wrapper;
        }

        if (is_array($field)) {
            foreach ($this->normalizeWhereConditions($field) as [$column, $operator, $value]) {
                $this->context->applyWhere($column, $operator, $value);
            }
            return $this->context->wrapper;
        }

        if (is_string($field)) {
            if (trim($field) === '') {
                return $this->context->wrapper;
            }
            if (is_array($op) && preg_match('/^[a-zA-Z_][a-zA-Z0-9_.|]*$/', $field)) {
                // TP5 supports several comparisons on the same field.
                foreach ([$op, $condition] as $comparison) {
                    if (is_array($comparison)) {
                        $this->context->applyWhere($field, (string) $comparison[0], $comparison[1] ?? null);
                    }
                }
                return $this->context->wrapper;
            }
            if (is_array($op)) {
                throw new InvalidArgumentException('Expected comparison tuples; use whereRaw() for SQL bindings.');
            }
            if ($op === null && $condition === null) {
                if ($argumentCount === 1) {
                    throw new InvalidArgumentException('A string WHERE requires a value; use whereRaw() for SQL.');
                } else {
                    $this->context->applyWhere($field, '=', null);
                }
                return $this->context->wrapper;
            }
            if ($condition === null && !in_array(strtolower((string) $op), ['null', 'not null', 'notnull'], true)) {
                $this->context->applyWhere($field, '=', $op);
                return $this->context->wrapper;
            }
            $this->context->applyWhere($field, (string) $op, $condition);
        }

        return $this->context->wrapper;
    }
    public function whereOr(mixed $field, mixed $op = null, mixed $condition = null): ThinkQueryBuilder
    {
        if ($field instanceof Closure) {
            $this->context->query()->orWhere(function (Builder $sub) use ($field) {
                $wrapper = new \think\db\Query($this->context->table(), $sub);
                $field($wrapper);
            });
            return $this->context->wrapper;
        }

        if (is_array($field)) {
            $conditions = $this->normalizeWhereConditions($field);
            $this->context->query()->orWhere(function (Builder $sub) use ($conditions) {
                $wrapper = $this->context->newQuery($sub);
                foreach ($conditions as [$column, $operator, $value]) {
                    $this->context->nestedWhere($wrapper, $column, $operator, $value, 'or');
                }
            });
            return $this->context->wrapper;
        }

        if (is_string($field)) {
            if ($condition === null) {
                $this->context->applyWhere($field, '=', $op, 'or');
            } else {
                $this->context->applyWhere($field, (string) $op, $condition, 'or');
            }
        }

        return $this->context->wrapper;
    }
    public function normalizeWhereConditions(array $conditions): array
    {
        $normalized = [];
        foreach ($conditions as $key => $value) {
            if (is_int($key)) {
                if (!is_array($value) || !array_is_list($value) || count($value) < 2 || count($value) > 4) {
                    throw new InvalidArgumentException('Expected a column and operator in each WHERE tuple.');
                }
                if (count($value) === 4 && (!is_string($value[3]) || !in_array(strtoupper(trim($value[3])), ['AND', 'OR'], true))) {
                    throw new InvalidArgumentException('Expected a column and operator in each WHERE tuple.');
                }
                [$column, $operator] = $value;
                $value = $value[2] ?? null;
            } else {
                $column = $key;
                $operator = '=';
                if (is_array($value)) {
                    if (!array_is_list($value) || $value === [] || count($value) > 2) {
                        throw new InvalidArgumentException('Expected an operator and optional value in the WHERE condition.');
                    }
                    $operator = $value[0];
                    $value = $value[1] ?? null;
                }
            }
            if (!is_string($column) || trim($column) === '' || !is_string($operator)) {
                throw new InvalidArgumentException('Invalid WHERE column or operator.');
            }
            foreach (explode('|', $column) as $part) Identifiers::column($part);
            $normalized[] = [$column, $operator, $value];
        }

        return $normalized;
    }
    public function applyWhere(string $col, string $op, mixed $val, string $boolean = 'and'): void
    {
        $boolean = Identifiers::boolean($boolean);
        if (str_contains($col, '|')) {
            $cols = array_map(Identifiers::column(...), explode('|', $col));
            $method = $boolean === 'or' ? 'orWhere' : 'where';
            $this->context->query()->{$method}(function (Builder $sub) use ($cols, $op, $val) {
                $wrapper = $this->context->newQuery($sub);
                foreach ($cols as $idx => $c) {
                    $this->context->nestedWhere($wrapper, $c, $op, $val, $idx === 0 ? 'and' : 'or');
                }
            });
            return;
        }

        $norm = strtolower(trim($op));
        $map = [
            'eq' => '=',
            'neq' => '<>',
            'ne' => '<>',
            'gt' => '>',
            'egt' => '>=',
            'gte' => '>=',
            'lt' => '<',
            'elt' => '<=',
            'lte' => '<=',
        ];
        if (isset($map[$norm])) {
            $norm = $map[$norm];
        }

        $wCol = $this->context->wrapCol($col);
        match ($norm) {
            'in' => $this->context->query()->whereIn($wCol, is_array($val) ? $val : explode(',', (string) $val), $boolean),
            'not in', 'notin' => $this->context->query()->whereNotIn($wCol, is_array($val) ? $val : explode(',', (string) $val), $boolean),
            'between' => $this->context->query()->whereBetween($wCol, is_array($val) ? $val : explode(',', (string) $val), $boolean),
            'not between', 'notbetween' => $this->context->query()->whereNotBetween($wCol, is_array($val) ? $val : explode(',', (string) $val), $boolean),
            'null' => $this->context->query()->whereNull($wCol, $boolean),
            'not null', 'notnull' => $this->context->query()->whereNotNull($wCol, $boolean),
            'like' => $this->context->query()->where($wCol, 'like', $val, $boolean),
            'not like', 'notlike' => $this->context->query()->where($wCol, 'not like', $val, $boolean),
            'exp' => throw new InvalidArgumentException('Unsupported WHERE operator: exp.'),
            default => $this->context->query()->where($wCol, $norm, $val, $boolean),
        };
    }
    public function whereIn(string $field, array|string|null $values, string $boolean = 'and'): ThinkQueryBuilder
    {
        $values ??= [];
        $vals = is_array($values) ? $values : ($values === '' ? [] : explode(',', $values));
        $this->context->query()->whereIn($this->context->wrapCol($field), $vals, Identifiers::boolean($boolean));
        return $this->context->wrapper;
    }
    public function whereNotIn(string $field, array|string|null $values, string $boolean = 'and'): ThinkQueryBuilder
    {
        $values ??= [];
        $vals = is_array($values) ? $values : ($values === '' ? [] : explode(',', $values));
        $this->context->query()->whereNotIn($this->context->wrapCol($field), $vals, Identifiers::boolean($boolean));
        return $this->context->wrapper;
    }
    public function whereLike(string $field, mixed $value, string $boolean = 'and'): ThinkQueryBuilder
    {
        $this->context->applyWhere($field, 'like', $value, $boolean);
        return $this->context->wrapper;
    }
    public function whereNotLike(string $field, mixed $value, string $boolean = 'and'): ThinkQueryBuilder
    {
        $this->context->applyWhere($field, 'not like', $value, $boolean);
        return $this->context->wrapper;
    }
    public function whereNull(string $field, string $boolean = 'and'): ThinkQueryBuilder
    {
        $this->context->query()->whereNull($this->context->wrapCol($field), Identifiers::boolean($boolean));
        return $this->context->wrapper;
    }
    public function whereNotNull(string $field, string $boolean = 'and'): ThinkQueryBuilder
    {
        $this->context->query()->whereNotNull($this->context->wrapCol($field), Identifiers::boolean($boolean));
        return $this->context->wrapper;
    }
    public function whereRaw(string $sql, array $bind = [], string $boolean = 'and'): ThinkQueryBuilder
    {
        if (!empty($bind) && !array_is_list($bind)) {
            $ordered = [];
            $sql = preg_replace_callback('/:([a-zA-Z0-9_]+)/', static function ($m) use ($bind, &$ordered) {
                $ordered[] = $bind[$m[1]] ?? null;
                return '?';
            }, $sql);
            $bind = $ordered;
        }
        $this->context->query()->whereRaw($sql, $bind, $boolean);
        return $this->context->wrapper;
    }
    public function whereBetween(string $field, array|string $values, string $boolean = 'and'): ThinkQueryBuilder
    {
        $vals = is_array($values) ? $values : explode(',', $values);
        $this->context->query()->whereBetween($this->context->wrapCol($field), $vals, Identifiers::boolean($boolean));
        return $this->context->wrapper;
    }
}
