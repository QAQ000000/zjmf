<?php

namespace App\Support\ThinkQuery;

use App\Support\ThinkCollection;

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
        $column = Identifiers::column($field);
        if (str_contains($column, '.')) {
            $row = (array) $this->context->query()->selectRaw(Identifiers::quote($column).' as _val')->first();
            return $row['_val'] ?? $default;
        }
        $val = $this->context->query()->value($column);
        return $val ?? $default;
    }
    public function column(string|array $field, string $key = ''): array
    {
        if ($key !== '') $key = Identifiers::name($key);
        if (is_array($field)) {
            $field = array_map(Identifiers::column(...), $field);
        } elseif (!str_contains($field, ',')) {
            $field = Identifiers::column($field);
        }
        if (is_string($field) && str_contains($field, ',')) {
            $cols = array_map(Identifiers::column(...), explode(',', $field));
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
            $colName = substr($field, strrpos($field, '.') + 1);
            $quoted = Identifiers::quote($field);
            return $this->context->query()->selectRaw($quoted . " as `{$colName}`")->pluck($colName)->all();
        }

        if ($key !== '') {
            return $this->context->query()->pluck($field, $key)->all();
        }

        return $this->context->query()->pluck($field)->all();
    }
}
