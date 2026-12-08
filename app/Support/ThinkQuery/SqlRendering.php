<?php

namespace App\Support\ThinkQuery;

use Closure;
use InvalidArgumentException;

final class SqlRendering
{
    public function __construct(private readonly QueryContext $context) {}

    /**
     * 旧版 TP5 的 buildSql()：返回内联绑定值的 SQL 片段，
     * 常用于子查询拼接（如 whereExists / 原生 SQL 嵌入）。
     * Laravel 的 Query\Builder 没有该方法，这里按 TP5 语义补上——
     * 返回带反引号标识符、参数已内联的 SELECT 语句。
     */
    public function buildSql(): string
    {
        // Laravel quotes through the connection and substitutes only SQL placeholders,
        // preserving literal question marks and the current MySQL SQL mode.
        return '('.$this->context->query()->toRawSql().')';
    }
}
