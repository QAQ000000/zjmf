<?php

namespace App\Services\Logic;

use App\Services\Bots\BotNotifications;
use Illuminate\Support\Facades\DB;

final class UpstreamHostActivation
{
    public static function afterRetry(array $host, int $remoteId): array
    {
        $identity = array_intersect_key($host, array_flip(['id', 'uid', 'productid', 'orderid']))
            + ['dcimid' => $remoteId] + HostUpstreamBinding::snapshot($host);
        $current = DB::table('host')->where($identity);
        $state = $current->value('domainstatus');
        $detail = [];
        if ($state === 'Pending' && ($identity['binding_zjmf_api_id'] ?? 0) > 0 && $remoteId > 0) {
            $detail = HostHeaderUpstream::zjmf(['zjmf_api_id' => $identity['binding_zjmf_api_id'], 'dcimid' => $remoteId], timeout: 5)['host_data'] ?? [];
            self::activateFinance($identity + ['domainstatus' => 'Pending'], $detail);
            // A callback may have completed the same instance while the request was in flight.
            $state = $current->value('domainstatus');
        }
        if ($state === 'Active') {
            return ['status' => 200, 'msg' => '主机已激活'];
        }
        if ($state !== 'Pending' || empty($identity['binding_zjmf_api_id']) || $remoteId <= 0) {
            return ['status' => 409, 'msg' => '实例绑定或状态已变更，请核查'];
        }

        $pending = ($detail['domainstatus'] ?? null) === 'Pending' && self::matchesFinanceHost($identity, $detail);

        return ['status' => 200, 'pending' => true, 'msg' => $pending ? '上游已受理，等待开通' : '上游已受理，等待自动核查'];
    }

    public static function activateFinance(array $host, array $detail): void
    {
        if (($detail['domainstatus'] ?? null) !== 'Active' || ! self::matchesFinanceHost($host, $detail)) {
            return;
        }
        // Only the first writer for the original binding may complete activation.
        if (DB::table('host')->where($host)->update(self::fields($detail)) === 1) {
            self::completed($host);
        }
    }

    private static function matchesFinanceHost(array $host, array $detail): bool
    {
        // Finance 3.8 may omit the remote instance ID in /host/header.
        foreach (['id', 'host_id'] as $field) {
            if (array_key_exists($field, $detail) && ClientHostDetails::positiveId($detail[$field]) !== (int) $host['dcimid']) {
                return false;
            }
        }

        return (int) $host['binding_upstream_pid'] <= 0 || ! array_key_exists('productid', $detail)
            || ClientHostDetails::positiveId($detail['productid']) === (int) $host['binding_upstream_pid'];
    }

    public static function fields(array $detail): array
    {
        $update = ['domainstatus' => 'Active'];
        foreach (['dedicatedip', 'domain', 'username', 'os'] as $field) {
            if (is_string($detail[$field] ?? null)) {
                $update[$field] = $detail[$field];
            }
        }
        if (is_array($detail['assignedips'] ?? null)) {
            $update['assignedips'] = implode(',', array_filter($detail['assignedips'], 'is_string'));
        } elseif (is_string($detail['assignedips'] ?? null)) {
            $update['assignedips'] = $detail['assignedips'];
        }
        if (is_string($detail['password'] ?? null)) {
            $update['password'] = cmf_encrypt($detail['password']);
        }
        if (is_numeric($detail['port'] ?? null)) {
            $update['port'] = (int) $detail['port'];
        }
        if (is_numeric($detail['nextduedate'] ?? null) && $detail['nextduedate'] > 0) {
            $nextDue = (int) $detail['nextduedate'];
            $update['nextduedate'] = DB::raw("CASE WHEN nextduedate > {$nextDue} THEN nextduedate ELSE {$nextDue} END");
        }

        return $update;
    }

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
        if (! app(CheckoutHostCreation::class)->recordActivation((array) $host)) {
            app(RunMap::class)->saveMap([
                'host_id' => $id, 'active_type_param' => [(string) $id, ''],
                'description' => "订单 - 开通 Host ID:{$id}的产品成功",
            ], 1, 400, 1);
        }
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
