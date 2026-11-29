<?php

namespace App\Services\Logic;

use App\Support\ThinkDbBridge;
use App\Support\ThinkQueryBuilder;

final class DcimFlowPacketRecovery
{
    public function resume(array $purchase, bool $admin): void
    {
        $current = $this->instance($purchase)->where('domainstatus', 'Suspended')->find();
        $reason = explode('-', (string) ($current['suspendreason'] ?? ''), 2)[0];
        if (!$current || !in_array($reason, ['flow', '用量超额'], true)
            || ($current['nextduedate'] > 0 && $current['nextduedate'] <= time())) {
            return;
        }

        $service = app(Host::class);
        $service->is_admin = $admin;
        $result = $service->unsuspend($purchase['hostid'], 0, $reason);
        $success = ($result['status'] ?? null) === 200;
        $message = $success ? '成功' : '失败：'.($result['msg'] ?? '');
        (new RunMap())->saveMap([
            'host_id' => $purchase['hostid'],
            'active_type_param' => [$purchase['hostid'], 0, $reason, 0],
            'description' => '购买流量包后 - 解除暂停 Host ID:'.$purchase['hostid'].'的产品'.$message,
        ], (int) $success, 300, 3);
    }

    public function updateUsage(array $purchase, int $limit, float $used): void
    {
        $this->instance($purchase)->update(['bwlimit' => $limit, 'bwusage' => $used, 'lastupdate' => time()]);
    }

    private function instance(array $purchase): ThinkQueryBuilder
    {
        $host = ThinkDbBridge::name('host')->where('id', $purchase['hostid'])->where('dcimid', $purchase['dcimid']);
        if (isset($purchase['serverid'])) {
            $host->where('serverid', $purchase['serverid']);
        }
        if (isset($purchase['uid'])) {
            $host->where('uid', $purchase['uid']);
        }

        return $host;
    }
}
