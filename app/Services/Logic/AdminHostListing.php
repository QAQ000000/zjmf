<?php

namespace App\Services\Logic;

use App\Support\ThinkQueryBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

final class AdminHostListing
{
    public static function joinLatestCancellation(ThinkQueryBuilder $hosts): void
    {
        // The legacy query builder leaves the outer alias h unprefixed.
        $latest = self::latestCancellationId(DB::raw('h.id'));
        $table = DB::connection()->getTablePrefix().'cancel_requests';
        $hosts->getBuilder()->leftJoin(DB::raw("`{$table}` as `cr`"), static function (JoinClause $join) use ($latest): void {
            $join->where(DB::raw('cr.id'), '=', $latest);
        });
    }

    public static function latestCancellationId(string|Expression $hostId): Builder
    {
        return DB::table('cancel_requests')->select('id')->whereColumn('relid', $hostId)
            ->where('delete_time', 0)->whereIn('type', ['Immediate', 'Endofbilling'])->whereIn('status', [0, 2])
            ->orderByDesc('id')->limit(1);
    }

    public static function total(ThinkQueryBuilder $hosts): int|string
    {
        $total = $hosts->fieldRaw(
            'SUM(CASE WHEN h.billingcycle = ? THEN h.firstpaymentamount ELSE h.amount END) AS amount',
            ['onetime']
        )->find()['amount'];

        return $total === null ? 0 : bcadd((string) $total, '0', 2);
    }
}
