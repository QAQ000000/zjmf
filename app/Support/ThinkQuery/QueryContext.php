<?php

namespace App\Support\ThinkQuery;

use App\Support\ThinkQueryBuilder;
use Closure;
use Illuminate\Database\Query\Builder;

/** Bind protected operations and mutable builder state to the original wrapper. */
final readonly class QueryContext
{
    public function __construct(
        public ThinkQueryBuilder $wrapper,
        private Closure $query,
        private Closure $table,
        private Closure $fetchSql,
        private Closure $wrapCol,
        private Closure $applyWhere,
        private Closure $normalizeTimeBound,
        private Closure $normalizeJoinTable,
        private Closure $stripPrefix,
        private Closure $applyPagination,
        private Closure $applyWithAttr,
        private Closure $newQuery,
        private Closure $nestedWhere,
        private Closure $nestedPagination,
        private Closure $strtotime,
    ) {}

    public function query(): Builder
    {
        return ($this->query)();
    }

    public function table(): string
    {
        return ($this->table)();
    }

    public function fetchSql(): bool
    {
        return ($this->fetchSql)();
    }

    public function wrapCol(...$arguments)
    {
        return ($this->wrapCol)(...$arguments);
    }

    public function applyWhere(...$arguments)
    {
        return ($this->applyWhere)(...$arguments);
    }

    public function normalizeTimeBound(...$arguments)
    {
        return ($this->normalizeTimeBound)(...$arguments);
    }

    public function normalizeJoinTable(...$arguments)
    {
        return ($this->normalizeJoinTable)(...$arguments);
    }

    public function stripPrefix(...$arguments)
    {
        return ($this->stripPrefix)(...$arguments);
    }

    public function applyPagination()
    {
        return ($this->applyPagination)();
    }

    public function applyWithAttr(...$arguments)
    {
        return ($this->applyWithAttr)(...$arguments);
    }

    public function newQuery(...$arguments)
    {
        return ($this->newQuery)(...$arguments);
    }

    public function nestedWhere(...$arguments)
    {
        return ($this->nestedWhere)(...$arguments);
    }

    public function nestedPagination(...$arguments)
    {
        return ($this->nestedPagination)(...$arguments);
    }

    public function strtotime(...$arguments)
    {
        return ($this->strtotime)(...$arguments);
    }
}
