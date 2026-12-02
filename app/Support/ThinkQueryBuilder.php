<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * ThinkPHP 5.1 Query Builder compatibility wrapper around Laravel's Query\Builder.
 */
class ThinkQueryBuilder
{
    protected Builder $query;
    protected string $table;
    protected ?string $alias = null;
    /** @var array<string, callable> */
    protected array $withAttrs = [];
    protected array $pendingData = [];
    protected bool $fetchSql = false;
    protected ?int $tpPage = null;
    protected ?int $tpPageRows = null;
    protected ?int $tpLimit = null;
    protected ?int $tpOffset = null;

    public function __construct(string $table, ?Builder $query = null)
    {
        $table = trim($table);
        $prefix = DB::connection()->getTablePrefix();
        if (preg_match('/^([^\s]+)\s+(?:as\s+)?([a-zA-Z0-9_]+)$/i', $table, $m)) {
            $this->table = Str::snake($m[1]);
            $this->alias = $m[2];
            $rawTable = ($prefix !== '' && !str_starts_with($this->table, $prefix)) ? $prefix . $this->table : $this->table;
            $this->query = $query ?? DB::table(DB::raw("`{$rawTable}` as `{$this->alias}`"));
        } else {
            $this->table = Str::snake($table);
            $this->query = $query ?? DB::table($this->table);
        }
    }

    /**
     * 用一段已渲染好的子查询 SQL 构造查询，等价于 TP5 的 Db::table('(select ...) x')。
     * buildSql() 的返回值正是这种形态，用于把子查询嵌进主查询。
     */
    public static function fromSubquery(string $sql): static
    {
        $sql = trim($sql);
        // 去掉 buildSql 自带的最外层括号，Laravel 的 fromSub 会重新加
        while (str_starts_with($sql, '(') && str_ends_with($sql, ')')) {
            $sql = trim(substr($sql, 1, -1));
        }

        $instance = (new \ReflectionClass(static::class))->newInstanceWithoutConstructor();
        $instance->table = '';
        $instance->alias = null;
        $instance->withAttrs = [];
        $instance->pendingData = [];
        $instance->fetchSql = false;
        $instance->tpPage = null;
        $instance->tpPageRows = null;
        $instance->tpLimit = null;
        $instance->tpOffset = null;
        $instance->query = DB::table(DB::raw('(' . $sql . ')'));
        return $instance;
    }

    public function getBuilder(): Builder
    {
        return $this->query;
    }

    public function name(string $table): static
    {
        // Reuse the table/alias normalization without losing fields or filters.
        $named = new self($table);
        $this->table = $named->table;
        $this->alias = $named->alias;
        $this->query->from($named->query->from);
        return $this;
    }

    public function union(mixed $union, bool $all = false): static
    {
        if (empty($union)) {
            return $this;
        }

        // TP5 applies ORDER BY to the combined result, regardless of call order.
        if (empty($this->query->unions)) {
            $this->query->unionOrders = $this->query->orders;
            $this->query->orders = null;
            $this->query->setBindings($this->query->getRawBindings()['order'], 'unionOrder');
            $this->query->setBindings([], 'order');
        }

        foreach (is_array($union) ? $union : [$union] as $branch) {
            if ($branch instanceof Closure) {
                $sub = new \think\db\Query($this->table, $this->query->newQuery()->from($this->table));
                $branch($sub);
                $sub->applyPagination();
                $branch = $sub->getBuilder();
            } elseif ($branch instanceof self) {
                $branch->applyPagination();
                $branch = $branch->getBuilder();
            } elseif (is_string($branch)) {
                $prefix = $this->query->getConnection()->getTablePrefix();
                $sql = preg_replace_callback('/__([A-Z0-9_-]+)__/U',
                    static fn ($match) => $prefix . strtolower($match[1]), $branch);
                $branch = $this->query->newQuery()->fromRaw('(' . $sql . ') as tp_union')->select('*');
            }
            // Pass builders directly so Laravel retains each branch's bindings.
            $this->query->union($branch, $all);
        }

        // TP5 stores one UNION type shared by all branches.
        foreach (array_keys($this->query->unions) as $index) {
            $this->query->unions[$index]['all'] = $all;
        }
        return $this;
    }

    public function unionAll(mixed $union): static
    {
        return $this->union($union, true);
    }

    public function alias(string|array $alias): static
    {
        if (is_array($alias)) {
            $aliasName = reset($alias);
        } else {
            $aliasName = trim($alias);
        }
        $this->alias = $aliasName;

        // 子查询表：from 已经是 DB::raw('(select ...)')，直接补别名，
        // 不能再拼表名前缀，否则整段 SQL 会被当成表名。
        if ($this->table === '') {
            $this->query->from(DB::raw($this->currentFromSql() . ' as `' . $aliasName . '`'));
            return $this;
        }

        $prefix = DB::connection()->getTablePrefix();
        $rawTable = ($prefix !== '' && !str_starts_with($this->table, $prefix)) ? $prefix . $this->table : $this->table;
        $this->query->from(DB::raw("`{$rawTable}` as `{$aliasName}`"));
        return $this;
    }

    /**
     * 取当前 from 子句的原始 SQL 片段（用于子查询补别名）。
     */
    protected function currentFromSql(): string
    {
        $from = $this->query->from;
        if ($from instanceof \Illuminate\Database\Query\Expression) {
            return (string) $from->getValue($this->query->getGrammar());
        }
        return (string) $from;
    }

    public function field(string|array|bool $field, bool $except = false): static
    {
        if ($field === true || $field === '*') {
            $this->query->select('*');
            return $this;
        }

        if ($except) {
            $exclude = is_array($field) ? $field : array_map('trim', explode(',', (string) $field));
            try {
                $cols = \Illuminate\Support\Facades\Schema::getColumnListing($this->table);
                $keep = array_values(array_diff($cols, $exclude));
                if (!empty($keep)) {
                    $quoted = array_map(fn ($c) => '`' . $c . '`', $keep);
                    $this->query->selectRaw(implode(', ', $quoted));
                    return $this;
                }
            } catch (\Throwable) {
            }
            $this->query->select('*');
            return $this;
        }

        if (is_string($field)) {
            $field = trim($field);
            if ($field === '' || $field === '*') {
                $this->query->select('*');
                return $this;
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
                $this->query->selectRaw(implode(', ', $parts));
                return $this;
            }
            $this->query->selectRaw($field);
            return $this;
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
                $this->query->selectRaw(implode(', ', $cols));
            }
        }

        return $this;
    }

    public function fieldRaw(string $sql, array $bindings = []): static
    {
        $this->query->selectRaw($sql, $bindings);
        return $this;
    }

    protected function wrapCol(string $col): mixed
    {
        $col = trim($col);
        if (str_contains($col, '.') && !str_contains($col, '(') && !str_contains($col, ' ')) {
            $parts = explode('.', $col, 2);
            return DB::raw('`' . trim($parts[0], '`') . '`.`' . trim($parts[1], '`') . '`');
        }
        return $col;
    }

    public function where(mixed $field, mixed $op = null, mixed $condition = null): static
    {
        if ($field instanceof Closure) {
            $this->query->where(function (Builder $sub) use ($field) {
                $wrapper = new \think\db\Query($this->table, $sub);
                $field($wrapper);
            });
            return $this;
        }

        if (is_array($field)) {
            foreach ($this->normalizeWhereConditions($field) as [$column, $operator, $value]) {
                $this->applyWhere($column, $operator, $value);
            }
            return $this;
        }

        if (is_string($field)) {
            if (trim($field) === '') {
                return $this;
            }
            if (is_array($op) && preg_match('/^[a-zA-Z_][a-zA-Z0-9_.|]*$/', $field)) {
                // TP5 supports several comparisons on the same field.
                foreach ([$op, $condition] as $comparison) {
                    if (is_array($comparison)) {
                        $this->applyWhere($field, (string) $comparison[0], $comparison[1] ?? null);
                    }
                }
                return $this;
            }
            if (is_array($op) && $condition === null) {
                $sql = $field;
                $bindings = [];
                if (array_is_list($op)) {
                    $bindings = $op;
                } else {
                    $sql = preg_replace_callback('/:([a-zA-Z0-9_]+)/', static function ($m) use ($op, &$bindings) {
                        $bindings[] = $op[$m[1]] ?? null;
                        return '?';
                    }, $sql);
                }
                $this->query->whereRaw($sql, $bindings);
                return $this;
            }
            if ($op === null && $condition === null) {
                if (func_num_args() === 1) {
                    $this->query->whereRaw($field);
                } else {
                    $this->applyWhere($field, '=', null);
                }
                return $this;
            }
            if ($condition === null && !in_array(strtolower((string) $op), ['null', 'not null', 'notnull'], true)) {
                $this->applyWhere($field, '=', $op);
                return $this;
            }
            $this->applyWhere($field, (string) $op, $condition);
        }

        return $this;
    }

    public function whereOr(mixed $field, mixed $op = null, mixed $condition = null): static
    {
        if ($field instanceof Closure) {
            $this->query->orWhere(function (Builder $sub) use ($field) {
                $wrapper = new \think\db\Query($this->table, $sub);
                $field($wrapper);
            });
            return $this;
        }

        if (is_array($field)) {
            $conditions = $this->normalizeWhereConditions($field);
            $this->query->orWhere(function (Builder $sub) use ($conditions) {
                $wrapper = new static($this->table, $sub);
                foreach ($conditions as [$column, $operator, $value]) {
                    $wrapper->applyWhere($column, $operator, $value, 'or');
                }
            });
            return $this;
        }

        if (is_string($field)) {
            if ($condition === null) {
                $this->applyWhere($field, '=', $op, 'or');
            } else {
                $this->applyWhere($field, (string) $op, $condition, 'or');
            }
        }

        return $this;
    }

    private function normalizeWhereConditions(array $conditions): array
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
            $normalized[] = [$column, $operator, $value];
        }

        return $normalized;
    }

    protected function applyWhere(string $col, string $op, mixed $val, string $boolean = 'and'): void
    {
        if (str_contains($col, '|')) {
            $cols = array_filter(array_map('trim', explode('|', $col)));
            $method = $boolean === 'or' ? 'orWhere' : 'where';
            $this->query->{$method}(function (Builder $sub) use ($cols, $op, $val) {
                $wrapper = new static($this->table, $sub);
                foreach ($cols as $idx => $c) {
                    $wrapper->applyWhere($c, $op, $val, $idx === 0 ? 'and' : 'or');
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

        $wCol = $this->wrapCol($col);
        match ($norm) {
            'in' => $this->query->whereIn($wCol, is_array($val) ? $val : explode(',', (string) $val), $boolean),
            'not in', 'notin' => $this->query->whereNotIn($wCol, is_array($val) ? $val : explode(',', (string) $val), $boolean),
            'between' => $this->query->whereBetween($wCol, is_array($val) ? $val : explode(',', (string) $val), $boolean),
            'not between', 'notbetween' => $this->query->whereNotBetween($wCol, is_array($val) ? $val : explode(',', (string) $val), $boolean),
            'null' => $this->query->whereNull($wCol, $boolean),
            'not null', 'notnull' => $this->query->whereNotNull($wCol, $boolean),
            'like' => $this->query->where($wCol, 'like', $val, $boolean),
            'not like', 'notlike' => $this->query->where($wCol, 'not like', $val, $boolean),
            'exp' => throw new InvalidArgumentException('Unsupported WHERE operator: exp.'),
            default => $this->query->where($wCol, $norm, $val, $boolean),
        };
    }

    public function whereIn(string $field, array|string|null $values, string $boolean = 'and'): static
    {
        $values ??= [];
        $vals = is_array($values) ? $values : ($values === '' ? [] : explode(',', $values));
        $this->query->whereIn($this->wrapCol($field), $vals, $boolean);
        return $this;
    }

    public function whereNotIn(string $field, array|string|null $values, string $boolean = 'and'): static
    {
        $values ??= [];
        $vals = is_array($values) ? $values : ($values === '' ? [] : explode(',', $values));
        $this->query->whereNotIn($this->wrapCol($field), $vals, $boolean);
        return $this;
    }

    public function whereLike(string $field, mixed $value, string $boolean = 'and'): static
    {
        $this->applyWhere($field, 'like', $value, $boolean);
        return $this;
    }

    public function whereNotLike(string $field, mixed $value, string $boolean = 'and'): static
    {
        $this->applyWhere($field, 'not like', $value, $boolean);
        return $this;
    }

    public function whereNull(string $field, string $boolean = 'and'): static
    {
        $this->query->whereNull($this->wrapCol($field), $boolean);
        return $this;
    }

    public function whereNotNull(string $field, string $boolean = 'and'): static
    {
        $this->query->whereNotNull($this->wrapCol($field), $boolean);
        return $this;
    }

    public function whereRaw(string $sql, array $bind = [], string $boolean = 'and'): static
    {
        if (!empty($bind) && !array_is_list($bind)) {
            $ordered = [];
            $sql = preg_replace_callback('/:([a-zA-Z0-9_]+)/', static function ($m) use ($bind, &$ordered) {
                $ordered[] = $bind[$m[1]] ?? null;
                return '?';
            }, $sql);
            $bind = $ordered;
        }
        $this->query->whereRaw($sql, $bind, $boolean);
        return $this;
    }

    public function whereBetween(string $field, array|string $values, string $boolean = 'and'): static
    {
        $vals = is_array($values) ? $values : explode(',', $values);
        $this->query->whereBetween($this->wrapCol($field), $vals, $boolean);
        return $this;
    }

    public function whereBetweenTime(string $field, int|string $startTime, int|string|null $endTime = null): static
    {
        $start = is_numeric($startTime) ? (int) $startTime : strtotime((string) $startTime);
        $end = $endTime === null
            ? ($start + 86399)
            : (is_numeric($endTime) ? (int) $endTime : strtotime((string) $endTime));
        $this->query->whereBetween($this->wrapCol($field), [$start, $end]);
        return $this;
    }

    public function whereTime(string $field, string|array $op, mixed $range = null): static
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
                return $this;
            }
            $from = $this->normalizeTimeBound($bounds[0]);
            $to = $this->normalizeTimeBound($bounds[1]);
            $method = $op === 'between' ? 'whereBetween' : 'whereNotBetween';
            $this->query->{$method}($this->wrapCol($field), [$from, $to]);
            return $this;
        }

        if ($range === null) {
            $range = $op;
            $op = '>';
        }

        if (is_array($range)) {
            // 兜底：区间但没给 between 关键字
            $bounds = array_values($range);
            if (count($bounds) >= 2) {
                $this->query->whereBetween($this->wrapCol($field), [
                    $this->normalizeTimeBound($bounds[0]),
                    $this->normalizeTimeBound($bounds[1]),
                ]);
            }
            return $this;
        }

        $op = match ($op) {
            'gt', '>' => '>',
            'egt', '>=', '>=' => '>=',
            'lt', '<' => '<',
            'elt', '<=', '<=' => '<=',
            '=', 'eq' => '=',
            default => $op,
        };

        $this->query->where($this->wrapCol($field), $op, $this->normalizeTimeBound($range));
        return $this;
    }

    /**
     * 把 TP5 的时间表达（today/yesterday/week/month/year/时间戳/日期串）归一化成时间戳。
     */
    protected function normalizeTimeBound(mixed $value): int
    {
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            return (int) $value;
        }

        return (int) match (strtolower((string) $value)) {
            'today', 'd' => strtotime('today'),
            'yesterday' => strtotime('yesterday'),
            'week', 'w' => strtotime('monday this week'),
            'month', 'm' => strtotime(date('Y-m-01')),
            'year', 'y' => strtotime(date('Y-01-01')),
            default => strtotime((string) $value) ?: 0,
        };
    }

    public function join(string|array $join, string $condition = '', string $type = 'INNER'): static
    {
        $tableSpec = $this->normalizeJoinTable($join);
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
            'left' => $this->query->leftJoin($tableSpec, $callback),
            'right' => $this->query->rightJoin($tableSpec, $callback),
            default => $this->query->join($tableSpec, $callback),
        };

        return $this;
    }

    public function leftJoin(string|array $join, string $condition = ''): static
    {
        return $this->join($join, $condition, 'LEFT');
    }

    public function rightJoin(string|array $join, string $condition = ''): static
    {
        return $this->join($join, $condition, 'RIGHT');
    }

    protected function normalizeJoinTable(string|array $join): mixed
    {
        $prefix = DB::connection()->getTablePrefix();
        $resolve = function (string $t): string {
            $t = preg_replace_callback('/__([A-Z0-9_]+)__/', static fn ($m) => strtolower($m[1]), $t);
            return Str::snake($this->stripPrefix($t));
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

    protected function stripPrefix(string $table): string
    {
        $prefix = DB::connection()->getTablePrefix();
        if ($prefix !== '' && str_starts_with($table, $prefix)) {
            return substr($table, strlen($prefix));
        }
        return $table;
    }

    public function order(string|array|null $field, ?string $order = null): static
    {
        // 旧版 ThinkPHP 允许 order(null) / order('')，视为不排序而非报错
        if ($field === null || $field === '') {
            return $this;
        }

        if (is_array($field)) {
            foreach ($field as $col => $dir) {
                if (is_string($dir)) {
                    if (is_int($col)) {
                        $this->order($dir);
                    } else {
                        $this->order($col, $dir);
                    }
                }
            }
            return $this;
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
                $this->query->orderBy($this->wrapCol($column), $direction);
            }
        }

        return $this;
    }

    public function orderRaw(string $sql): static
    {
        $this->query->orderByRaw($sql);
        return $this;
    }

    public function orderField(string $field, array $values, string $order = 'ASC'): static
    {
        if (empty($values)) {
            return $this;
        }
        $col = str_contains($field, '.') ? $field : "`{$field}`";
        $placeholders = implode(', ', array_fill(0, count($values), '?'));
        $dir = strtolower($order) === 'desc' ? 'desc' : 'asc';
        $this->query->orderByRaw("FIELD({$col}, {$placeholders}) {$dir}", array_values($values));
        return $this;
    }

    public function group(string|array $group): static
    {
        if (is_array($group)) {
            $this->query->groupByRaw(implode(', ', $group));
        } else {
            $this->query->groupByRaw($group);
        }
        return $this;
    }

    public function having(string $having): static
    {
        $this->query->havingRaw($having);
        return $this;
    }

    public function distinct(bool $distinct = true): static
    {
        $this->query->distinct($distinct);
        return $this;
    }

    /**
     * 旧版 TP5 的 setField()：直接更新单个字段（等价于 update + where）。
     * 返回受影响行数，与 TP5 行为一致。
     */
    public function setField(string $field, mixed $value): int
    {
        $this->requireWriteCondition();
        return $this->query->update([$field => $value]);
    }

    /**
     * 旧版 TP5 的 buildSql()：返回带绑定参数占位替换前的 SQL 片段，
     * 常用于子查询拼接（如 whereExists / 原生 SQL 嵌入）。
     * Laravel 的 Query\Builder 没有该方法，这里按 TP5 语义补上——
     * 返回带反引号标识符、参数已内联的 SELECT 语句。
     */
    public function buildSql(): string
    {
        $sql = $this->query->toSql();
        $bindings = $this->query->getBindings();

        foreach ($bindings as $binding) {
            $value = match (true) {
                is_null($binding) => 'NULL',
                is_bool($binding) => $binding ? '1' : '0',
                is_int($binding), is_float($binding) => (string) $binding,
                default => "'" . addslashes((string) $binding) . "'",
            };
            // 只替换第一个未转义的 ? 占位符
            $sql = preg_replace('/\?/', $value, $sql, 1);
        }

        return '(' . $sql . ')';
    }

    public function limit(int|string $offset, ?int $length = null): static
    {
        if (is_string($offset) && str_contains($offset, ',')) {
            [$off, $len] = array_map('intval', explode(',', $offset, 2));
            $this->tpOffset = $off;
            $this->tpLimit = $len;
            return $this;
        }

        if ($length !== null) {
            $this->tpOffset = (int) $offset;
            $this->tpLimit = (int) $length;
        } else {
            $this->tpLimit = (int) $offset;
        }

        return $this;
    }

    public function page(int|string|null $page = 1, int|string|null $listRows = null): static
    {
        $page ??= 1;
        if (is_string($page) && str_contains($page, ',')) {
            [$p, $rows] = array_map('intval', explode(',', $page, 2));
            $this->tpPage = max(1, $p);
            $this->tpPageRows = max(1, $rows);
        } else {
            $this->tpPage = max(1, (int) $page);
            if ($listRows !== null) {
                $this->tpPageRows = max(1, (int) $listRows);
            }
        }
        return $this;
    }

    protected function applyPagination(): void
    {
        if ($this->tpPage !== null) {
            $rows = $this->tpPageRows ?? $this->tpLimit ?? 10;
            $this->query->offset(($this->tpPage - 1) * $rows)->limit($rows);
        } else {
            if ($this->tpOffset !== null) {
                $this->query->offset($this->tpOffset);
            }
            if ($this->tpLimit !== null) {
                $this->query->limit($this->tpLimit);
            }
        }
    }

    public function lock(bool|string $lock = true): static
    {
        if ($lock) {
            $this->query->lockForUpdate();
        }
        return $this;
    }

    public function strict(bool $strict = true): static
    {
        return $this;
    }

    public function withAttr(string|array $name, ?callable $callback = null): static
    {
        if (is_array($name)) {
            foreach ($name as $k => $cb) {
                $this->withAttrs[$k] = $cb;
            }
        } elseif ($callback !== null) {
            $this->withAttrs[$name] = $callback;
        }
        return $this;
    }

    public function fetchSql(bool $fetch = true): static
    {
        $this->fetchSql = $fetch;
        return $this;
    }

    protected function applyWithAttr(array $row): array
    {
        foreach ($this->withAttrs as $field => $cb) {
            $row[$field] = $cb($row[$field] ?? null, $row);
        }
        return $row;
    }

    public function find(mixed $id = null): ?array
    {
        if ($id !== null) {
            $this->query->where('id', '=', $id);
        }
        $this->applyPagination();
        if ($this->fetchSql) {
            return ['sql' => $this->query->toSql()];
        }
        $row = $this->query->first();
        if ($row === null) {
            return null;
        }
        return $this->applyWithAttr((array) $row);
    }

    public function select(): ThinkCollection|string
    {
        $this->applyPagination();
        if ($this->fetchSql) {
            return $this->query->toSql();
        }
        $rows = $this->query->get()->map(fn ($r) => $this->applyWithAttr((array) $r))->all();
        return new ThinkCollection($rows);
    }

    public function cursor(): \Generator
    {
        $this->applyPagination();
        foreach ($this->query->cursor() as $row) {
            yield $this->applyWithAttr((array) $row);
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
            $row = (array) $this->query->selectRaw($expr . ' as `' . $alias . '`')->first();
            return $row[$alias] ?? $default;
        }

        if (str_contains($field, '.')) {
            [$tbl, $col] = explode('.', $field, 2);
            $quoted = '`' . trim($tbl, '` ') . '`.`' . trim($col, '` ') . '`';
            $row = (array) $this->query->selectRaw($quoted . ' as _val')->first();
            return $row['_val'] ?? $default;
        }
        $val = $this->query->value($field);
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
            $rows = $this->query->selectRaw($expr . ' as `' . $alias . '`')
                ->get()
                ->map(fn ($r) => (array) $r)
                ->all();
            return array_column($rows, $alias);
        }

        if (is_string($field) && str_contains($field, ',')) {
            $cols = array_map('trim', explode(',', $field));
            $rows = $this->query->get($cols)->map(fn ($r) => (array) $r)->all();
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
            return $this->query->selectRaw($quoted . " as `{$colName}`")->pluck($colName)->all();
        }

        if ($key !== '') {
            return $this->query->pluck($field, $key)->all();
        }

        return $this->query->pluck($field)->all();
    }

    public function count(string $field = '*'): int
    {
        // Count grouped rows in SQL, keeping explicit projections for GROUP BY / HAVING aliases.
        if (!empty($this->query->groups)) {
            $grouped = clone $this->query;
            if ($grouped->unions === null && !$grouped->distinct
                && ($grouped->columns === null || $grouped->columns === ['*'])) {
                $grouped->select(DB::raw('1'));
            }

            return $grouped->getCountForPagination();
        }

        return (int) $this->query->count($field === '*' ? '*' : $this->wrapCol($field));
    }

    public function sum(string $field): float|int
    {
        return $this->query->sum($this->wrapCol($field));
    }

    public function min(string $field): mixed
    {
        return $this->query->min($this->wrapCol($field));
    }

    public function max(string $field): mixed
    {
        return $this->query->max($this->wrapCol($field));
    }

    public function avg(string $field): mixed
    {
        return $this->query->avg($this->wrapCol($field));
    }

    public function data(array $data): static
    {
        $this->pendingData = $data;
        return $this;
    }

    public function insert(array $data = [], bool $replace = false, bool $getLastInsID = false): int|bool
    {
        $payload = !empty($data) ? $data : $this->pendingData;
        if ($getLastInsID) {
            return $this->query->insertGetId($payload);
        }
        return $this->query->insert($payload);
    }

    public function insertGetId(array $data = []): int
    {
        $payload = !empty($data) ? $data : $this->pendingData;
        return $this->query->insertGetId($payload);
    }

    public function insertAll(array $dataSet): int
    {
        if (empty($dataSet)) {
            return 0;
        }
        $this->query->insert($dataSet);
        return count($dataSet);
    }

    public function update(array $data = []): int
    {
        $payload = !empty($data) ? $data : $this->pendingData;
        if (empty($this->query->wheres) && isset($payload['id'])) {
            $pk = $payload['id'];
            unset($payload['id']);
            $this->query->where('id', '=', $pk);
        }
        $this->requireWriteCondition();
        return $this->query->update($payload);
    }

    public function delete(mixed $data = null): int
    {
        if ($data !== null) {
            if (is_array($data)) {
                $this->query->whereIn('id', $data);
            } else {
                $this->query->where('id', '=', $data);
            }
        }
        $this->requireWriteCondition();
        return $this->query->delete();
    }

    private function requireWriteCondition(): void
    {
        if (empty($this->query->wheres)) {
            throw new InvalidArgumentException('UPDATE and DELETE require a WHERE condition or a primary key.');
        }
    }

    public function setInc(string $field, int|float $step = 1): int
    {
        $this->requireWriteCondition();
        return $this->query->increment($field, $step);
    }

    public function setDec(string $field, int|float $step = 1): int
    {
        $this->requireWriteCondition();
        return $this->query->decrement($field, $step);
    }

    public function inc(string $field, int|float $step = 1): static
    {
        $this->setInc($field, $step);
        return $this;
    }

    public function dec(string $field, int|float $step = 1): static
    {
        $this->setDec($field, $step);
        return $this;
    }

    public function paginate(int|array|null $listRows = null, bool $simple = false, array $config = []): mixed
    {
        $perPage = is_int($listRows) ? $listRows : (int) ($listRows['list_rows'] ?? 15);
        return $this->query->paginate($perPage);
    }

    public function __call(string $method, array $arguments): mixed
    {
        $result = $this->query->{$method}(...$arguments);
        if ($result instanceof Builder) {
            return $this;
        }
        return $result;
    }
}
