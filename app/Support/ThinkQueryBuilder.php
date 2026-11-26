<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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

    public function getBuilder(): Builder
    {
        return $this->query;
    }

    public function alias(string|array $alias): static
    {
        if (is_array($alias)) {
            $aliasName = reset($alias);
        } else {
            $aliasName = trim($alias);
        }
        $this->alias = $aliasName;
        $prefix = DB::connection()->getTablePrefix();
        $rawTable = ($prefix !== '' && !str_starts_with($this->table, $prefix)) ? $prefix . $this->table : $this->table;
        $this->query->from(DB::raw("`{$rawTable}` as `{$aliasName}`"));
        return $this;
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
            foreach ($field as $k => $v) {
                if (is_int($k) && is_array($v)) {
                    // [['col', '=', 1], ['col2', 'in', [1,2]]]
                    $col = $v[0] ?? null;
                    $operator = $v[1] ?? '=';
                    $val = $v[2] ?? null;
                    if ($col !== null) {
                        $this->applyWhere($col, $operator, $val);
                    }
                } elseif (is_string($k)) {
                    if (is_array($v) && isset($v[0])) {
                        $this->applyWhere($k, $v[0], $v[1] ?? null);
                    } else {
                        $this->query->where($this->wrapCol($k), '=', $v);
                    }
                }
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
                $this->query->whereRaw($field);
                return $this;
            }
            if ($condition === null && !in_array(strtolower((string) $op), ['null', 'not null', 'notnull'], true)) {
                $this->query->where($this->wrapCol($field), '=', $op);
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
            $this->query->orWhere(function (Builder $sub) use ($field) {
                $wrapper = new static($this->table, $sub);
                foreach ($field as $key => $value) {
                    if (is_int($key) && is_array($value)) {
                        $wrapper->whereOr($value[0], $value[1] ?? '=', $value[2] ?? null);
                    } elseif (is_string($key)) {
                        if (is_array($value) && isset($value[0])) {
                            $wrapper->applyWhere($key, (string) $value[0], $value[1] ?? null, 'or');
                        } else {
                            $sub->orWhere($wrapper->wrapCol($key), '=', $value);
                        }
                    }
                }
            });
            return $this;
        }

        if (is_string($field)) {
            if ($condition === null) {
                $this->query->orWhere($this->wrapCol($field), '=', $op);
            } else {
                $this->applyWhere($field, (string) $op, $condition, 'or');
            }
        }

        return $this;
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
            'exp' => $this->query->whereRaw("{$col} {$val}", [], $boolean),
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

    public function whereTime(string $field, string $op, mixed $range = null): static
    {
        if ($range === null) {
            $range = $op;
            $op = '>=';
        }
        $ts = match (strtolower((string) $range)) {
            'today', 'd' => strtotime('today'),
            'yesterday' => strtotime('yesterday'),
            'week', 'w' => strtotime('monday this week'),
            'month', 'm' => strtotime(date('Y-m-01')),
            'year', 'y' => strtotime(date('Y-01-01')),
            default => is_numeric($range) ? (int) $range : strtotime((string) $range),
        };
        $this->query->where($this->wrapCol($field), $op, $ts);
        return $this;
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

    public function order(string|array $field, ?string $order = null): static
    {
        if (is_array($field)) {
            foreach ($field as $col => $dir) {
                if (is_int($col)) {
                    $this->order((string) $dir);
                } else {
                    $this->query->orderBy($this->wrapCol($col), strtolower((string) $dir) === 'desc' ? 'desc' : 'asc');
                }
            }
            return $this;
        }

        if ($order !== null) {
            $this->query->orderBy($this->wrapCol($field), strtolower($order) === 'desc' ? 'desc' : 'asc');
            return $this;
        }

        foreach (explode(',', $field) as $segment) {
            $segment = trim($segment);
            if ($segment === '') {
                continue;
            }
            if (preg_match('/^(.+?)\s+(asc|desc)$/i', $segment, $m)) {
                $this->query->orderBy($this->wrapCol(trim($m[1])), strtolower($m[2]));
            } elseif (!str_contains($segment, '(') && !str_contains($segment, ' ')) {
                $this->query->orderBy($this->wrapCol($segment));
            } else {
                $this->query->orderByRaw($segment);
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
        return $this->query->delete();
    }

    public function setInc(string $field, int|float $step = 1): int
    {
        return $this->query->increment($field, $step);
    }

    public function setDec(string $field, int|float $step = 1): int
    {
        return $this->query->decrement($field, $step);
    }

    public function inc(string $field, int|float $step = 1): static
    {
        $this->query->increment($field, $step);
        return $this;
    }

    public function dec(string $field, int|float $step = 1): static
    {
        $this->query->decrement($field, $step);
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
