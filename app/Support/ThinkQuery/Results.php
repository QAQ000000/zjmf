<?php

namespace App\Support\ThinkQuery;

use App\Support\ThinkCollection;
use Closure;
use InvalidArgumentException;

final class Results
{
    public function __construct(private readonly QueryContext $context) {}

    public function find(mixed $id = null): ?array
    {
        if ($id !== null) {
            $this->context->query()->where('id', '=', $id);
        }
        $this->context->applyPagination();
        if ($this->context->fetchSql()) {
            return ['sql' => $this->context->query()->toSql()];
        }
        $row = $this->context->query()->first();
        if ($row === null) {
            return null;
        }
        return $this->context->applyWithAttr((array) $row);
    }
    public function select(): ThinkCollection|string
    {
        $this->context->applyPagination();
        if ($this->context->fetchSql()) {
            return $this->context->query()->toSql();
        }
        $rows = $this->context->query()->get()->map(fn ($r) => $this->context->applyWithAttr((array) $r))->all();
        return new ThinkCollection($rows);
    }
    public function cursor(): \Generator
    {
        $this->context->applyPagination();
        foreach ($this->context->query()->cursor() as $row) {
            yield $this->context->applyWithAttr((array) $row);
        }
    }
    public function value(string $field, mixed $default = null): mixed
    {
        // 旧版高频写法：value('FROM_UNIXTIME(create_time,\'%Y\') as year')
        // 这类裸 SQL 表达式交给 Laravel 的 value() 会被当成列名，这里改用 selectRaw。
        if (str_contains($field, '(')) {
            $alias = '_val';
            if (preg_match('/\s+as\s+([`\w]+)\s*$/i', $field, $m)) {
                $alias = trim($m[1], '`');
                $expr = preg_replace('/\s+as\s+[`\w]+\s*$/i', '', $field);
            } else {
                $expr = $field;
            }
            $row = (array) $this->context->query()->selectRaw($expr . ' as `' . $alias . '`')->first();
            return $row[$alias] ?? $default;
        }

        if (str_contains($field, '.')) {
            [$tbl, $col] = explode('.', $field, 2);
            $quoted = '`' . trim($tbl, '` ') . '`.`' . trim($col, '` ') . '`';
            $row = (array) $this->context->query()->selectRaw($quoted . ' as _val')->first();
            return $row['_val'] ?? $default;
        }
        $val = $this->context->query()->value($field);
        return $val ?? $default;
    }
    public function column(string|array $field, string $key = ''): array
    {
        // 裸 SQL 表达式（FROM_UNIXTIME / CONCAT / IF 等）：交给 selectRaw 后取列
        if (is_string($field) && str_contains($field, '(')) {
            $alias = null;
            $expr = $field;
            if (preg_match('/\s+as\s+([`\w]+)\s*$/i', $field, $m)) {
                $alias = trim($m[1], '`');
                $expr = preg_replace('/\s+as\s+[`\w]+\s*$/i', '', $field);
            }
            $alias = $alias ?: '_expr';
            $rows = $this->context->query()->selectRaw($expr . ' as `' . $alias . '`')
                ->get()
                ->map(fn ($r) => (array) $r)
                ->all();
            return array_column($rows, $alias);
        }

        if (is_string($field) && str_contains($field, ',')) {
            $cols = array_map('trim', explode(',', $field));
            $rows = $this->context->query()->get($cols)->map(fn ($r) => (array) $r)->all();
            if ($key !== '') {
                $out = [];
                foreach ($rows as $row) {
                    $out[$row[$key]] = $row;
                }
                return $out;
            }
            if (count($cols) === 2) {
                $out = [];
                foreach ($rows as $row) {
                    $out[$row[$cols[0]]] = $row[$cols[1]] ?? null;
                }
                return $out;
            }
            return $rows;
        }

        if ($key === '' && is_string($field) && str_contains($field, '.')) {
            [$tbl, $col] = explode('.', $field, 2);
            $colName = trim($col, '` ');
            $quoted = '`' . trim($tbl, '` ') . '`.`' . $colName . '`';
            return $this->context->query()->selectRaw($quoted . " as `{$colName}`")->pluck($colName)->all();
        }

        if ($key !== '') {
            return $this->context->query()->pluck($field, $key)->all();
        }

        return $this->context->query()->pluck($field)->all();
    }
}
