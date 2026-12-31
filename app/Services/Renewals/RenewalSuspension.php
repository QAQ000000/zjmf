<?php

namespace App\Services\Renewals;

use app\common\model\HostModel;
use App\Services\Billing\Core\CreditSuspension;
use App\Services\Logic\Host;
use App\Services\Logic\RunMap;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class RenewalSuspension
{
    public static function eligible(int $hostId, int $uid, ?int $creditInvoiceId = null): Builder
    {
        if ($creditInvoiceId !== null) {
            return CreditSuspension::eligible($hostId, $uid, $creditInvoiceId);
        }

        // Legacy credit suspensions also used the translated service-expiry reason.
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
        // The customer may have repaid while expired and renewed the service later.
        $reason = DB::table('host')->where('id', $hostId)->where('uid', $uid)->value('suspendreason');

        return self::resumeDue($hostId, $uid, $send, '产品续费', CreditSuspension::invoiceId((string) $reason));
    }

    public static function resumePayment(int $hostId, int $uid, ?int $creditInvoiceId = null): bool
    {
        return self::resumeDue($hostId, $uid, 1, $creditInvoiceId === null ? '账单支付' : '信用额还款', $creditInvoiceId);
    }

    private static function resumeDue(int $hostId, int $uid, int $send, string $origin, ?int $creditInvoiceId): bool
    {
        // An unrelated restriction does not make payment or renewal fail.
        if (! self::eligible($hostId, $uid, $creditInvoiceId)->exists()) {
            return true;
        }

        $module = app(Host::class);
        $module->is_admin = true;
        $result = $module->unsuspend($hostId, $send, 'due', false, $creditInvoiceId);
        $success = ($result['status'] ?? 0) == 200;
        $upstream = (new HostModel)->isZjmfApi($hostId);
        $params = [$hostId, $send, 'due', 0];
        if ($creditInvoiceId !== null) {
            $params['credit_invoice_id'] = $creditInvoiceId;
        }
        (new RunMap)->saveMap([
            'host_id' => $hostId, 'active_type_param' => $params,
            'description' => "{$origin} - 解除暂停 Host ID:{$hostId}".($success ? '成功' : '失败：'.($result['msg'] ?? '')),
        ], $success ? 1 : 0, $upstream ? 400 : 300, 3);

        return $success;
    }
}
