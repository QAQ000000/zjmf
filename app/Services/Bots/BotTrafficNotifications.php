<?php

namespace App\Services\Bots;

use Illuminate\Support\Facades\DB;

final class BotTrafficNotifications
{
    public function crossed(array $before, int $templateId, float $threshold): void
    {
        app(BotNotifications::class)->attempt(function () use ($before, $templateId, $threshold): void {
            $previousPercent = ($before['bwlimit'] ?? 0) > 0 ? (float) $before['bwusage'] / $before['bwlimit'] * 100 : 0;
            $host = DB::table('host')->where('id', $before['id'])->where('uid', $before['uid'])
                ->where('domainstatus', 'Active')->first(['uid', 'bwlimit', 'bwusage', 'serverid', 'dcimid']);
            if (!$host || $templateId <= 0 || $previousPercent > $threshold || $host->bwlimit <= 0
                || (float) $host->bwusage / $host->bwlimit * 100 <= $threshold) {
                return;
            }
            foreach (['serverid', 'dcimid'] as $key) {
                if (isset($before[$key]) && (int) $before[$key] !== (int) $host->$key) {
                    return;
                }
            }
            $occurrence = 'host:traffic:'.$before['id'].':'.($before['lastupdate'] ?? 0).':'.$threshold;
            app(BotPublisher::class)->publish('product', '流量使用提醒', 'product', (int) $before['id'],
                'client', (int) $host->uid, $occurrence, ['client_id' => (int) $host->uid,
                    'host_id' => (int) $before['id'], 'template_id' => $templateId]);
        });
    }
}
