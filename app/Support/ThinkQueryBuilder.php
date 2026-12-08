<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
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
        if ($table === '' && $query !== null) {
            $this->table = '';
            $this->query = $query;
            return;
        }
        $prefix = DB::connection()->getTablePrefix();
        if (preg_match('/^([^\s]+)\s+(?:as\s+)?([a-zA-Z0-9_]+)$/i', $table, $m)) {
            $this->table = ThinkQuery\Identifiers::name(Str::snake($m[1]));
            $this->alias = ThinkQuery\Identifiers::name($m[2]);
            $rawTable = ($prefix !== '' && !str_starts_with($this->table, $prefix)) ? $prefix . $this->table : $this->table;
            $this->query = $query ?? DB::table(DB::raw("`{$rawTable}` as `{$this->alias}`"));
        } else {
            $this->table = ThinkQuery\Identifiers::name(Str::snake($table));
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

    /** @see ThinkQuery\QueryStructure::union() */
    public function union(mixed $union, bool $all = false): static
    {
        return (new ThinkQuery\QueryStructure($this->queryContext()))->union($union, $all);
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
        $aliasName = ThinkQuery\Identifiers::name($aliasName);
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

    /** @see ThinkQuery\QueryStructure::field() */
    public function field(string|array|bool $field, bool $except = false): static
    {
        return (new ThinkQuery\QueryStructure($this->queryContext()))->field($field, $except);
    }

    /** @see ThinkQuery\QueryStructure::fieldRaw() */
    public function fieldRaw(string $sql, array $bindings = []): static
    {
        return (new ThinkQuery\QueryStructure($this->queryContext()))->fieldRaw($sql, $bindings);
    }

    /** @see ThinkQuery\QueryStructure::wrapCol() */
    protected function wrapCol(string $col): mixed
    {
        return (new ThinkQuery\QueryStructure($this->queryContext()))->wrapCol($col);
    }

    /** @see ThinkQuery\Conditions::where() */
    public function where(mixed $field, mixed $op = null, mixed $condition = null): static
    {
        return (new ThinkQuery\Conditions($this->queryContext()))->where($field, $op, $condition, func_num_args());
    }

    /** @see ThinkQuery\Conditions::whereOr() */
    public function whereOr(mixed $field, mixed $op = null, mixed $condition = null): static
    {
        return (new ThinkQuery\Conditions($this->queryContext()))->whereOr($field, $op, $condition);
    }

    /** @see ThinkQuery\Conditions::applyWhere() */
    protected function applyWhere(string $col, string $op, mixed $val, string $boolean = 'and'): void
    {
        (new ThinkQuery\Conditions($this->queryContext()))->applyWhere($col, $op, $val, $boolean);
    }

    /** @see ThinkQuery\Conditions::whereIn() */
    public function whereIn(string $field, array|string|null $values, string $boolean = 'and'): static
    {
        return (new ThinkQuery\Conditions($this->queryContext()))->whereIn($field, $values, $boolean);
    }

    /** @see ThinkQuery\Conditions::whereNotIn() */
    public function whereNotIn(string $field, array|string|null $values, string $boolean = 'and'): static
    {
        return (new ThinkQuery\Conditions($this->queryContext()))->whereNotIn($field, $values, $boolean);
    }

    /** @see ThinkQuery\Conditions::whereLike() */
    public function whereLike(string $field, mixed $value, string $boolean = 'and'): static
    {
        return (new ThinkQuery\Conditions($this->queryContext()))->whereLike($field, $value, $boolean);
    }

    /** @see ThinkQuery\Conditions::whereNotLike() */
    public function whereNotLike(string $field, mixed $value, string $boolean = 'and'): static
    {
        return (new ThinkQuery\Conditions($this->queryContext()))->whereNotLike($field, $value, $boolean);
    }

    /** @see ThinkQuery\Conditions::whereNull() */
    public function whereNull(string $field, string $boolean = 'and'): static
    {
        return (new ThinkQuery\Conditions($this->queryContext()))->whereNull($field, $boolean);
    }

    /** @see ThinkQuery\Conditions::whereNotNull() */
    public function whereNotNull(string $field, string $boolean = 'and'): static
    {
        return (new ThinkQuery\Conditions($this->queryContext()))->whereNotNull($field, $boolean);
    }

    /** @see ThinkQuery\Conditions::whereRaw() */
    public function whereRaw(string $sql, array $bind = [], string $boolean = 'and'): static
    {
        return (new ThinkQuery\Conditions($this->queryContext()))->whereRaw($sql, $bind, $boolean);
    }

    /** @see ThinkQuery\Conditions::whereBetween() */
    public function whereBetween(string $field, array|string $values, string $boolean = 'and'): static
    {
        return (new ThinkQuery\Conditions($this->queryContext()))->whereBetween($field, $values, $boolean);
    }

    /** @see ThinkQuery\TimeConditions::whereBetweenTime() */
    public function whereBetweenTime(string $field, int|string $startTime, int|string|null $endTime = null): static
    {
        return (new ThinkQuery\TimeConditions($this->queryContext()))->whereBetweenTime($field, $startTime, $endTime);
    }

    /** @see ThinkQuery\TimeConditions::whereTime() */
    public function whereTime(string $field, string|array $op, mixed $range = null): static
    {
        return (new ThinkQuery\TimeConditions($this->queryContext()))->whereTime($field, $op, $range);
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

    /** @see ThinkQuery\QueryStructure::join() */
    public function join(string|array $join, string $condition = '', string $type = 'INNER'): static
    {
        return (new ThinkQuery\QueryStructure($this->queryContext()))->join($join, $condition, $type);
    }

    public function leftJoin(string|array $join, string $condition = ''): static
    {
        return $this->join($join, $condition, 'LEFT');
    }

    public function rightJoin(string|array $join, string $condition = ''): static
    {
        return $this->join($join, $condition, 'RIGHT');
    }

    /** @see ThinkQuery\QueryStructure::normalizeJoinTable() */
    protected function normalizeJoinTable(string|array $join): mixed
    {
        return (new ThinkQuery\QueryStructure($this->queryContext()))->normalizeJoinTable($join);
    }

    /** @see ThinkQuery\QueryStructure::stripPrefix() */
    protected function stripPrefix(string $table): string
    {
        return (new ThinkQuery\QueryStructure($this->queryContext()))->stripPrefix($table);
    }

    /** @see ThinkQuery\QueryStructure::order() */
    public function order(string|array|null $field, ?string $order = null): static
    {
        return (new ThinkQuery\QueryStructure($this->queryContext()))->order($field, $order);
    }

    /** @see ThinkQuery\QueryStructure::orderRaw() */
    public function orderRaw(string $sql): static
    {
        return (new ThinkQuery\QueryStructure($this->queryContext()))->orderRaw($sql);
    }

    /** @see ThinkQuery\QueryStructure::orderField() */
    public function orderField(string $field, array $values, string $order = 'ASC'): static
    {
        return (new ThinkQuery\QueryStructure($this->queryContext()))->orderField($field, $values, $order);
    }

    /** @see ThinkQuery\QueryStructure::group() */
    public function group(string|array $group): static
    {
        return (new ThinkQuery\QueryStructure($this->queryContext()))->group($group);
    }

    /** @see ThinkQuery\QueryStructure::having() */
    public function having(string $column, mixed $operator = null, mixed $value = null): static
    {
        return (new ThinkQuery\QueryStructure($this->queryContext()))->having($column, $operator, $value);
    }

    /** @see ThinkQuery\QueryStructure::distinct() */
    public function distinct(bool $distinct = true): static
    {
        return (new ThinkQuery\QueryStructure($this->queryContext()))->distinct($distinct);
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

    /** @see ThinkQuery\SqlRendering::buildSql() */
    public function buildSql(): string
    {
        return (new ThinkQuery\SqlRendering($this->queryContext()))->buildSql();
    }

    /** @see ThinkQuery\Pagination */
    public function limit(int|string $offset, ?int $length = null): static
    {
        ThinkQuery\Pagination::limit($offset, $length, $this->tpOffset, $this->tpLimit);
        return $this;
    }

    /** @see ThinkQuery\Pagination */
    public function page(int|string|null $page = 1, int|string|null $listRows = null): static
    {
        ThinkQuery\Pagination::page($page, $listRows, $this->tpPage, $this->tpPageRows);
        return $this;
    }

    /** @see ThinkQuery\Pagination */
    protected function applyPagination(): void
    {
        ThinkQuery\Pagination::apply($this->query, $this->tpPage, $this->tpPageRows, $this->tpLimit, $this->tpOffset);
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

    /** @see ThinkQuery\Results::find() */
    public function find(mixed $id = null): ?array
    {
        return (new ThinkQuery\Results($this->queryContext()))->find($id);
    }

    /** @see ThinkQuery\Results::select() */
    public function select(): ThinkCollection|string
    {
        return (new ThinkQuery\Results($this->queryContext()))->select();
    }

    /** @see ThinkQuery\Results::cursor() */
    public function cursor(): \Generator
    {
        yield from (new ThinkQuery\Results($this->queryContext()))->cursor();
    }

    /** @see ThinkQuery\Results::value() */
    public function value(string $field, mixed $default = null): mixed
    {
        return (new ThinkQuery\Results($this->queryContext()))->value($field, $default);
    }

    /** @see ThinkQuery\Results::column() */
    public function column(string|array $field, string $key = ''): array
    {
        return (new ThinkQuery\Results($this->queryContext()))->column($field, $key);
    }

    /** @see ThinkQuery\Aggregates::count() */
    public function count(string $field = '*'): int
    {
        return (new ThinkQuery\Aggregates($this->queryContext()))->count($field);
    }

    /** @see ThinkQuery\Aggregates::sum() */
    public function sum(string $field): float|int
    {
        return (new ThinkQuery\Aggregates($this->queryContext()))->sum($field);
    }

    /** @see ThinkQuery\Aggregates::min() */
    public function min(string $field): mixed
    {
        return (new ThinkQuery\Aggregates($this->queryContext()))->min($field);
    }

    /** @see ThinkQuery\Aggregates::max() */
    public function max(string $field): mixed
    {
        return (new ThinkQuery\Aggregates($this->queryContext()))->max($field);
    }

    /** @see ThinkQuery\Aggregates::avg() */
    public function avg(string $field): mixed
    {
        return (new ThinkQuery\Aggregates($this->queryContext()))->avg($field);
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

    /**
     * ThinkPHP 5.1 Collection-style `get($id)`: fetch one row by primary key.
     * Without this, the call reached Laravel's `get($columns)`, which treated the id as a
     * column list and produced "select `1` from ..." — a 500 for the client group detail.
     */
    public function get(int|string|array|null $id = null): mixed
    {
        if ($id === null) {
            return $this->query->get();
        }
        // The builder wraps a query builder, not a model; every legacy table here keys on id.
        $key = 'id';
        if (is_array($id) && $id !== [] && array_is_list($id)) {
            $rows = $this->query->whereIn($key, $id)->get();

            return $rows->map(static fn ($row) => (array) $row)->all();
        }
        $row = $this->query->where($key, $id)->first();

        return $row === null ? null : (array) $row;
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

    private function queryContext(): ThinkQuery\QueryContext
    {
        return new ThinkQuery\QueryContext(
            wrapper: $this,
            query: fn () => $this->query,
            table: fn () => $this->table,
            fetchSql: fn () => $this->fetchSql,
            wrapCol: fn (...$arguments) => $this->wrapCol(...$arguments),
            applyWhere: fn (...$arguments) => $this->applyWhere(...$arguments),
            normalizeTimeBound: fn (...$arguments) => $this->normalizeTimeBound(...$arguments),
            normalizeJoinTable: fn (...$arguments) => $this->normalizeJoinTable(...$arguments),
            stripPrefix: fn (...$arguments) => $this->stripPrefix(...$arguments),
            applyPagination: fn (...$arguments) => $this->applyPagination(...$arguments),
            applyWithAttr: fn (...$arguments) => $this->applyWithAttr(...$arguments),
            newQuery: fn (Builder $query) => new static($this->table, $query),
            nestedWhere: static fn (self $wrapper, ...$arguments) => $wrapper->applyWhere(...$arguments),
            nestedPagination: static fn (self $wrapper) => $wrapper->applyPagination(),
            strtotime: static fn (...$arguments) => strtotime(...$arguments),
        );
    }
}
