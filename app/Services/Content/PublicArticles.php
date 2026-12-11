<?php

namespace App\Services\Content;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class PublicArticles
{
    public static function categories(?int $section, bool $includeRoots = false): Builder
    {
        $roots = $section === null ? [1, 2] : [$section];
        $hiddenRoots = DB::table('news_type')->whereIn('id', $roots)->where('parent_id', 0)
            ->where('hidden', '<>', 0)->select('id');

        return DB::table('news_type')->where('hidden', 0)->where(static function (Builder $query) use ($roots, $hiddenRoots, $includeRoots): void {
            $query->whereIn('parent_id', $roots)->whereNotIn('parent_id', $hiddenRoots);
            if ($includeRoots) {
                $query->orWhere(static fn (Builder $root) => $root->whereIn('id', $roots)->where('parent_id', 0));
            }
        });
    }

    public static function query(?int $section = null): Builder
    {
        return DB::table('news_menu as m')->where('m.hidden', '0')
            ->whereIn('m.parent_id', self::categories($section, includeRoots: true)->select('id'));
    }
}
