<?php

namespace App\Services\Upgrades;

use Illuminate\Database\Query\Builder;

final class UpgradeQueryResults
{
	public static function selectPlanLabel(Builder $query, string $alias): Builder
	{
		$grammar = $query->getGrammar();
		$groupName = $grammar->wrap("pg.name");
		$productName = $grammar->wrap("p.name");
		$column = $grammar->wrap($alias);
		return $query->selectRaw("concat({$groupName}, ?, {$productName}) as {$column}", ["-"]);
	}
	public static function firstRow(Builder $query): ?array
	{
		$row = $query->first();
		return $row === null ? null : (array) $row;
	}
	public static function rows(Builder $query): array
	{
		return $query->get()->map(static fn (object $row): array => (array) $row)->all();
	}
}
