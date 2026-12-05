<?php

namespace App\Support\ThinkQuery;

use Closure;
use InvalidArgumentException;

final class SqlRendering
{
    public function __construct(private readonly QueryContext $context) {}

    /**
     * 旧版 TP5 的 buildSql()：返回带绑定参数占位替换前的 SQL 片段，
     * 常用于子查询拼接（如 whereExists / 原生 SQL 嵌入）。
     * Laravel 的 Query\Builder 没有该方法，这里按 TP5 语义补上——
     * 返回带反引号标识符、参数已内联的 SELECT 语句。
     */
    public function buildSql(): string
    {
        $sql = $this->context->query()->toSql();
        $bindings = $this->context->query()->getBindings();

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
}
