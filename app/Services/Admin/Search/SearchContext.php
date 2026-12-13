<?php

namespace App\Services\Admin\Search;

/** Existing filter metadata and sales visibility supplied by the legacy controller. */
final class SearchContext
{
    public function __construct(
        public readonly object $scope,
        public readonly array $fields = [],
        public readonly array $tables = [],
    ) {}
}
