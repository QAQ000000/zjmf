<?php

namespace App\Services\Client;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class ResourceApiReadModel
{
    public function summary(int $uid): array
    {
        $client = (array) DB::table('clients')->where('id', $uid)
            ->first(['api_open', 'api_create_time', 'lock_reason', 'api_lock_time', 'phonenumber']);
        $available = (bool) configuration('allow_resource_api');
        $requiresPhone = (bool) configuration('allow_resource_api_phone');
        $requiresRealname = (bool) configuration('allow_resource_api_realname');
        $hasPhone = (string) ($client['phonenumber'] ?? '') !== '';
        $verified = ! $requiresRealname || checkCertify($uid);
        unset($client['phonenumber']);
        $client['api_open'] = (int) ($client['api_open'] ?? 0);
        $client['api_create_time'] = (int) ($client['api_create_time'] ?? 0);
        $client['api_lock_time'] = (int) ($client['api_lock_time'] ?? 0);
        $client['lock_reason'] = (string) ($client['lock_reason'] ?? '');

        $pids = DB::table('api_resource_log')->where('uid', $uid)->where('pid', '>', 0)->distinct()->pluck('pid')->all();
        $hosts = DB::table('host')->where('uid', $uid)->whereIn('productid', $pids)
            ->selectRaw('COUNT(*) AS total, SUM(CASE WHEN domainstatus = ? THEN 1 ELSE 0 END) AS active', ['Active'])->first();
        $client['agent_count'] = count($pids);
        $client['host_count'] = (int) ($hosts->total ?? 0);
        $client['active_count'] = (int) ($hosts->active ?? 0);

        $today = CarbonImmutable::today(config('app.timezone'));
        $first = $today->subDays(6);
        $statistics = DB::table('api_resource_log')->where('uid', $uid)
            ->where('create_time', '>=', $first->getTimestamp())->where('create_time', '<', $today->addDay()->getTimestamp());
        $dates = [];
        for ($index = 0; $index < 7; $index++) {
            $start = $first->addDays($index);
            $dates[] = $start->format('Y-m-d');
            $statistics->selectRaw('SUM(CASE WHEN create_time >= ? AND create_time < ? THEN 1 ELSE 0 END) AS day_'.$index,
                [$start->getTimestamp(), $start->addDay()->getTimestamp()]);
        }
        $counts = (array) $statistics->first();
        $daily = [];
        for ($index = 0; $index < 7; $index++) {
            $daily[] = (int) ($counts['day_'.$index] ?? 0);
        }
        $client['api_count'] = $daily[5];
        $client['ratio'] = $daily[4] > 0 ? number_format($daily[5] / $daily[4] * 100, 2, '.', '').'%' : '0.00%';
        $client['up'] = $daily[5] >= $daily[4] ? 1 : 0;
        $freeProducts = DB::table('api_user_product as a')->leftJoin('products as p', 'p.id', '=', 'a.pid')->where('a.uid', $uid)
            ->get(['a.id', 'p.name', 'a.ontrial', 'a.qty'])->map(static fn ($row) => (array) $row)->all();

        return ['available' => $available, 'eligible' => $available && (! $requiresPhone || $hasPhone) && $verified,
            'requirements' => ['phone' => $requiresPhone && ! $hasPhone, 'realname' => $requiresRealname && ! $verified],
            'client' => $client, 'form_api' => $daily, 'dates' => $dates, 'free_products' => $freeProducts];
    }
}
