<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Compatibility bridge for ThinkPHP 5.1 think\Db static calls (6,500+ occurrences).
 */
class ThinkDbBridge
{
    public static function name(string $table): ThinkQueryBuilder
    {
        return new ThinkQueryBuilder($table);
    }

    public static function table(string $table): ThinkQueryBuilder
    {
        // buildSql() 返回的子查询形态：(select ... ) ，必须原样作为派生表使用，
        // 不能走表名前缀拼接，否则会把整段 SQL 当成表名而报语法错误。
        if (str_contains($table, '(')) {
            return ThinkQueryBuilder::fromSubquery($table);
        }

        $prefix = (string) config('database.connections.mysql.prefix', 'shd_');
        if ($prefix !== '' && str_starts_with($table, $prefix)) {
            $table = substr($table, strlen($prefix));
        }
        return new ThinkQueryBuilder($table);
    }

    public static function query(string $sql, array $bindings = []): array
    {
        return array_map(static fn ($r) => (array) $r, DB::select($sql, $bindings));
    }

    public static function execute(string $sql, array $bindings = []): int
    {
        return DB::affectingStatement($sql, $bindings);
    }

    public static function startTrans(): void
    {
        DB::beginTransaction();
    }

    public static function commit(): void
    {
        DB::commit();
    }

    public static function rollback(): void
    {
        DB::rollBack();
    }

    public static function transaction(callable $callback): mixed
    {
        return DB::transaction($callback);
    }

    public static function getLastSql(): string
    {
        $log = DB::getQueryLog();
        $last = end($log);
        return is_array($last) ? ($last['query'] ?? '') : '';
    }
}
