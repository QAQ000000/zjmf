<?php

namespace App\Services\Renewals;

use app\common\model\HostModel;
use App\Services\Logic\Host;
use App\Services\Logic\RunMap;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class RenewalSuspension
{
    public static function eligible(int $hostId, int $uid): Builder
    {
        // HostExpiry and CreditEnforcement both write the same translated expiry reason.
        return DB::table('host')->where('id', $hostId)->where('uid', $uid)
            ->where('domainstatus', 'Suspended')->where('nextduedate', '>', time())
            ->whereIn('suspendreason', ['due-服务已到期', 'due-Service expired'])
            ->whereNotExists(static function (Builder $query): void {
                $query->selectRaw('1')->from('orders as o')
                    ->join('invoices as source', 'source.id', '=', 'o.invoiceid')
                    ->join('invoices as debt', 'debt.id', '=', 'source.invoice_id')
                    ->whereColumn('o.id', 'host.orderid')->where('debt.type', 'credit_limit')
                    ->where('debt.delete_time', 0)->whereIn('debt.status', ['Unpaid', 'Overdue', 'Collections'])
                    ->where('debt.due_time', '<=', time());
            });
    }

    public static function resume(int $hostId, int $uid, int $send): bool
    {
        // A restriction unrelated to expiry does not make the renewal itself fail.
        if (! self::eligible($hostId, $uid)->exists()) {
            return true;
        }

        $module = app(Host::class);
        $module->is_admin = true;
        $result = $module->unsuspend($hostId, $send, 'due');
        $success = ($result['status'] ?? 0) == 200;
        $upstream = (new HostModel)->isZjmfApi($hostId);
        (new RunMap)->saveMap([
            'host_id' => $hostId, 'active_type_param' => [$hostId, $send, 'due', 0],
            'description' => "产品续费 - 解除暂停 Host ID:{$hostId}".($success ? '成功' : '失败：'.($result['msg'] ?? '')),
        ], $success ? 1 : 0, $upstream ? 400 : 300, 3);

        return $success;
    }
}
