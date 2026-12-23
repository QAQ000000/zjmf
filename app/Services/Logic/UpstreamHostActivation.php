<?php

namespace App\Services\Logic;

use App\Services\Bots\BotNotifications;
use Illuminate\Support\Facades\DB;

final class UpstreamHostActivation
{
    /** Only the writer that changed Pending to Active may send the welcome messages. */
    public static function completed(array $before): void
    {
        $id = (int) $before['id'];
        $host = DB::table('host as h')->leftJoin('products as p', 'h.productid', '=', 'p.id')
            ->where('h.id', $id)->where('h.uid', $before['uid'])->where('h.productid', $before['productid'])
            ->where('h.dcimid', $before['dcimid'])->where('h.domainstatus', 'Active')
            ->first(['h.*', 'p.name', 'p.welcome_email', 'p.server_group']);
        if (! $host) {
            return;
        }

        app(BotNotifications::class)->hostChanged($id, 'created', 'host:callback:'.$id, $before);
        self::welcomeSms($host);
        if ($host->welcome_email > 0) {
            app(Email::class)->sendEmail($host->welcome_email, $id, get_client_ip6());
        }
        $group = DB::table('server_groups')->where('id', $before['server_group'] ?? $host->server_group)->value('name');
        $server = DB::table('servers')->where('id', $host->serverid)->value('name');
        active_log_final(sprintf('开通host - User ID:%d - Host ID:%d - 服务器模块:%s - 接口:%s - IP:%s - 成功',
            $host->uid, $id, $group, $server, $host->dedicatedip), $host->uid, 2, $id);
        app(RunMap::class)->saveMap([
            'host_id' => $id, 'active_type_param' => [(string) $id, ''],
            'description' => "订单 - 开通 Host ID:{$id}的产品成功",
        ], 1, 400, 1);
        if (! empty(json_decode($host->stream_info ?? '', true)['downstream_url'])) {
            pushHostInfo($id, 'domainstatus', 'create');
        }
    }

    private static function welcomeSms(object $host): void
    {
        $template = array_column(config('message_template_type'), 'id', 'name')['default_product_welcome'];
        $sms = app(Sms::class);
        $client = check_type_is_use($template, $host->uid, $sms);
        if (! $client) {
            return;
        }
        $cycle = config('billing_cycle')[$host->billingcycle];
        $sms->sendSms($template, $client['phone_code'].$client['phonenumber'], [
            'product_name' => $host->name,
            'product_mainip' => $host->dedicatedip.($host->port ? ':'.$host->port : ''),
            'product_user' => $host->username,
            'product_passwd' => cmf_decrypt($host->password),
            'product_dcimbms_os' => $host->os,
            'product_addonip' => $host->assignedips,
            'product_first_time' => date('Y-m-d H:i:s', $host->create_time),
            'product_end_time' => in_array($cycle, ['免费', '一次性'], true) ? '不到期' : date('Y-m-d H:i:s', $host->nextduedate),
            'product_binlly_cycle' => $cycle,
        ], false, $host->uid);
    }
}
