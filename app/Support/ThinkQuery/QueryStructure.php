<?php

namespace App\Support\ThinkQuery;

use App\Support\ThinkQueryBuilder;
use Closure;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class QueryStructure
{
    public function __construct(private readonly QueryContext $context) {}

    public function union(mixed $union, bool $all = false): ThinkQueryBuilder
    {
        if (empty($union)) {
            return $this->context->wrapper;
        }

        // TP5 applies ORDER BY to the combined result, regardless of call order.
        if (empty($this->context->query()->unions)) {
            $this->context->query()->unionOrders = $this->context->query()->orders;
            $this->context->query()->orders = null;
            $this->context->query()->setBindings($this->context->query()->getRawBindings()['order'], 'unionOrder');
            $this->context->query()->setBindings([], 'order');
        }

        foreach (is_array($union) ? $union : [$union] as $branch) {
            if ($branch instanceof Closure) {
                $sub = new \think\db\Query($this->context->table(), $this->context->query()->newQuery()->from($this->context->table()));
                $branch($sub);
                $this->context->nestedPagination($sub);
                $branch = $sub->getBuilder();
            } elseif ($branch instanceof ThinkQueryBuilder) {
                $this->context->nestedPagination($branch);
                $branch = $branch->getBuilder();
            } elseif (is_string($branch)) {
                $prefix = $this->context->query()->getConnection()->getTablePrefix();
                $sql = preg_replace_callback('/__([A-Z0-9_-]+)__/U',
                    static fn ($match) => $prefix . strtolower($match[1]), $branch);
                $branch = $this->context->query()->newQuery()->fromRaw('(' . $sql . ') as tp_union')->select('*');
            }
            // Pass builders directly so Laravel retains each branch's bindings.
            $this->context->query()->union($branch, $all);
        }

        // TP5 stores one UNION type shared by all branches.
        foreach (array_keys($this->context->query()->unions) as $index) {
            $this->context->query()->unions[$index]['all'] = $all;
        }
        return $this->context->wrapper;
    }
    public function field(string|array|bool $field, bool $except = false): ThinkQueryBuilder
    {
        if ($field === true || $field === '*') {
            $this->context->query()->select('*');
            return $this->context->wrapper;
        }

        if ($except) {
            $exclude = is_array($field) ? $field : array_map('trim', explode(',', (string) $field));
            try {
                $cols = \Illuminate\Support\Facades\Schema::getColumnListing($this->context->table());
                $keep = array_values(array_diff($cols, $exclude));
                if (!empty($keep)) {
                    $quoted = array_map(fn ($c) => '`' . $c . '`', $keep);
                    $this->context->query()->selectRaw(implode(', ', $quoted));
                    return $this->context->wrapper;
                }
            } catch (\Throwable) {
            }
            $this->context->query()->select('*');
            return $this->context->wrapper;
        }

        if (is_string($field)) {
            $field = trim($field);
            if ($field === '' || $field === '*') {
                $this->context->query()->select('*');
                return $this->context->wrapper;
            }
            // Backtick-quote simple identifiers (e.g. reserved words like `desc`, `order`, `key`)
            if (!str_contains($field, '(')) {
                $parts = array_map(static function (string $part): string {
                    $p = trim($part);
                    if (preg_match('/^([a-zA-Z0-9_]+)\.([a-zA-Z0-9_]+)$/', $p, $m)) {
                        return "`{$m[1]}`.`{$m[2]}`";
                    }
                    if (preg_match('/^[a-zA-Z0-9_]+$/', $p)) {
                        return "`{$p}`";
                    }
                    return $p;
                }, explode(',', $field));
                $this->context->query()->selectRaw(implode(', ', $parts));
                return $this->context->wrapper;
            }
            $this->context->query()->selectRaw($field);
            return $this->context->wrapper;
        }

        if (is_array($field)) {
            $cols = [];
            foreach ($field as $k => $v) {
                if (is_string($k)) {
                    $cols[] = "{$k} as {$v}";
                } else {
                    $cols[] = preg_match('/^[a-zA-Z0-9_]+$/', (string) $v) ? "`{$v}`" : $v;
                }
            }
            if (!empty($cols)) {
                $this->context->query()->selectRaw(implode(', ', $cols));
            }
        }

        return $this->context->wrapper;
    }
    public function fieldRaw(string $sql, array $bindings = []): ThinkQueryBuilder
    {
        $this->context->query()->selectRaw($sql, $bindings);
        return $this->context->wrapper;
    }
    public function wrapCol(string $col): mixed
    {
        $col = trim($col);
        if (str_contains($col, '.') && !str_contains($col, '(') && !str_contains($col, ' ')) {
            $parts = explode('.', $col, 2);
            return DB::raw('`' . trim($parts[0], '`') . '`.`' . trim($parts[1], '`') . '`');
        }
        return $col;
    }
    public function join(string|array $join, string $condition = '', string $type = 'INNER'): ThinkQueryBuilder
    {
        $tableSpec = $this->context->normalizeJoinTable($join);
        $joinType = strtolower(trim($type));

        $callback = function (JoinClause $clause) use ($condition) {
            $parts = preg_split('/\s+and\s+/i', trim($condition)) ?: [];
            foreach ($parts as $part) {
                if (preg_match('/^\s*([a-zA-Z0-9_.`]+)\s*(=|<>|!=|>=|<=|>|<)\s*([a-zA-Z0-9_.`]+)\s*$/', $part, $m)) {
                    $left = trim($m[1], '` ');
                    $op = $m[2];
                    $right = trim($m[3], '` ');
                    if (str_contains($right, '.') && !is_numeric($right)) {
                        $clause->on(DB::raw($left), $op, DB::raw($right));
                    } else {
                        $clause->whereRaw("{$left} {$op} ?", [trim($right, "'\"")]);
                    }
                } elseif (trim($part) !== '') {
                    $clause->whereRaw($part);
                }
            }
        };

        match ($joinType) {
            'left' => $this->context->query()->leftJoin($tableSpec, $callback),
            'right' => $this->context->query()->rightJoin($tableSpec, $callback),
            default => $this->context->query()->join($tableSpec, $callback),
        };

        return $this->context->wrapper;
    }
    public function normalizeJoinTable(string|array $join): mixed
    {
        $prefix = DB::connection()->getTablePrefix();
        $resolve = function (string $t): string {
            $t = preg_replace_callback('/__([A-Z0-9_]+)__/', static fn ($m) => strtolower($m[1]), $t);
            return Str::snake($this->context->stripPrefix($t));
        };
        if (is_array($join)) {
            $table = $resolve((string) key($join));
            $alias = current($join);
            return DB::raw("`{$prefix}{$table}` as `{$alias}`");
        }

        $parts = preg_split('/\s+/', trim($join)) ?: [$join];
        $table = $resolve($parts[0]);
        $alias = count($parts) >= 2 ? end($parts) : $table;
        return DB::raw("`{$prefix}{$table}` as `{$alias}`");
    }
    public function stripPrefix(string $table): string
    {
        $prefix = DB::connection()->getTablePrefix();
        if ($prefix !== '' && str_starts_with($table, $prefix)) {
            return substr($table, strlen($prefix));
        }
        return $table;
    }
    public function order(string|array|null $field, ?string $order = null): ThinkQueryBuilder
    {
        // 旧版 ThinkPHP 允许 order(null) / order('')，视为不排序而非报错
        if ($field === null || $field === '') {
            return $this->context->wrapper;
        }

        if (is_array($field)) {
            foreach ($field as $col => $dir) {
                if (is_string($dir)) {
                    if (is_int($col)) {
                        $this->context->wrapper->order($dir);
                    } else {
                        $this->context->wrapper->order($col, $dir);
                    }
                }
            }
            return $this->context->wrapper;
        }

        $identifier = '[A-Za-z_][A-Za-z0-9_]*';
        $identifier = "(?:{$identifier}|`{$identifier}`)";
        $columnPattern = "({$identifier}(?:\.{$identifier})?)";
        $pattern = $order === null
            ? "/\A{$columnPattern}(?:\s+(asc|desc))?\z/i"
            : "/\A{$columnPattern}\z/";
        foreach ($order === null ? explode(',', $field) : [$field] as $segment) {
            if (preg_match($pattern, trim($segment), $parts) === 1) {
                $column = str_replace('`', '', $parts[1]);
                $direction = strtolower(trim($order ?? $parts[2] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
                $this->context->query()->orderBy($this->context->wrapCol($column), $direction);
            }
        }

        return $this->context->wrapper;
    }
    public function orderRaw(string $sql): ThinkQueryBuilder
    {
        $this->context->query()->orderByRaw($sql);
        return $this->context->wrapper;
    }
    public function orderField(string $field, array $values, string $order = 'ASC'): ThinkQueryBuilder
    {
        if (empty($values)) {
            return $this->context->wrapper;
        }
        $col = str_contains($field, '.') ? $field : "`{$field}`";
        $placeholders = implode(', ', array_fill(0, count($values), '?'));
        $dir = strtolower($order) === 'desc' ? 'desc' : 'asc';
        $this->context->query()->orderByRaw("FIELD({$col}, {$placeholders}) {$dir}", array_values($values));
        return $this->context->wrapper;
    }
    public function group(string|array $group): ThinkQueryBuilder
    {
        if (is_array($group)) {
            $this->context->query()->groupByRaw(implode(', ', $group));
        } else {
            $this->context->query()->groupByRaw($group);
        }
        return $this->context->wrapper;
    }
    public function having(string $having): ThinkQueryBuilder
    {
        $this->context->query()->havingRaw($having);
        return $this->context->wrapper;
    }
    public function distinct(bool $distinct = true): ThinkQueryBuilder
    {
        $this->context->query()->distinct($distinct);
        return $this->context->wrapper;
    }
}
