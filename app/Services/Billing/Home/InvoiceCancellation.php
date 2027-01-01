<?php

namespace App\Services\Billing\Home;

use App\Services\Logic\DcimAddOnCancellation;
use App\Services\Logic\InvoiceBalance;
use App\Services\Logic\InvoiceClosureGuard;
use App\Support\ContactPermissions;
use App\Support\ThinkDbBridge;
use Closure;
use DomainException;
use RuntimeException;

final class InvoiceCancellation
{
    public function __construct(
        private readonly mixed $request,
        private readonly Closure $language,
        private readonly Closure $log,
    ) {}

    /**
     * @title 删除订单
     * @description 接口说明:取消未支付账单及关联订单
     * @param .name:id type:int require:0  other: desc:账单ID
     * @url /invoices/:id
     * @method delete
     */
    public function deleteOrder()
    {
        $auth = $this->request instanceof \think\Request ? $this->request->laravelRequest() : request();
        ContactPermissions::require($auth, 'invoices');
        $id = $this->request->param()['id'] ?? null;
        $uid = $this->request->uid;
        if (!$id) {
            return jsons(['status' => 400, 'msg' => lang('ID_ERROR')]);
        }

        try {
            $orderIds = ThinkDbBridge::transaction(function () use ($id, $uid): array {
                $invoice = ThinkDbBridge::name('invoices')->where('id', $id)->where('uid', $uid)
                    ->where('status', 'Unpaid')->where('payment_status', '<>', 'Paid')->where('delete_time', 0)->lock()->find();
                if (!$invoice) {
                    throw new DomainException(lang('非未支付账单,不可删除!'));
                }
                if ($invoice['type'] === 'credit_limit') {
                    throw new DomainException(lang('信用额账单,不可删除!'));
                }
                $balance = app(InvoiceBalance::class);
                if (InvoiceClosureGuard::protects($invoice) || ($invoice['type'] === 'combine'
                    && ($invoice['credit'] > 0 || $balance->netReceipts((int) $id, lock: true) !== '0.00'))) {
                    throw new DomainException(lang('DELETE FAIL'));
                }

                $orders = ThinkDbBridge::name('orders')->where('invoiceid', $id)->where('delete_time', 0)
                    ->order('id')->lock()->select()->toArray();
                $orderIds = array_column($orders, 'id');
                $hosts = ThinkDbBridge::name('host')->whereIn('orderid', $orderIds)->field('id,uid,productid,domainstatus')
                    ->order('id')->lock()->select()->toArray();
                foreach ([...$orders, ...$hosts] as $related) {
                    if ((int) $related['uid'] !== (int) $uid) {
                        throw new DomainException(lang('DELETE FAIL'));
                    }
                }
                foreach ($hosts as $host) {
                    if ($invoice['type'] !== 'product' || $host['domainstatus'] !== 'Pending') {
                        throw new DomainException('产品非待开通,不可删除');
                    }
                }

                if ($invoice['credit'] > 0 && !$balance->remove($invoice)) {
                    throw new RuntimeException('未付款账单余额退回失败');
                }
                app(DcimAddOnCancellation::class)->releasePendingReservation($invoice);

                $now = time();
                $closed = ['status' => 'Cancelled', 'update_time' => $now];
                ThinkDbBridge::name('invoices')->where('id', $id)->update($closed);
                ThinkDbBridge::name('orders')->whereIn('id', $orderIds)->update($closed);
                ThinkDbBridge::name('host')->whereIn('id', array_column($hosts, 'id'))
                    ->update(['domainstatus' => 'Cancelled', 'update_time' => $now]);
                $quantities = array_count_values(array_column($hosts, 'productid'));
                ksort($quantities);
                foreach ($quantities as $productId => $quantity) {
                    ThinkDbBridge::name('products')->where('id', $productId)->where('stock_control', 1)->setInc('qty', $quantity);
                }

                return $orderIds;
            });
        } catch (DomainException $e) {
            return jsons(['status' => 400, 'msg' => $e->getMessage()]);
        } catch (\Throwable $e) {
            report($e);
            return jsons(['status' => 400, 'msg' => lang('DELETE FAIL')]);
        }

        $message = ($this->language)()['UserInvoice_home_deleteOrder_success'];
        foreach ($orderIds ?: [0] as $orderId) {
            ($this->log)(sprintf($message, $id, $orderId), $uid);
        }

        return jsons(['status' => 200, 'msg' => lang('DELETE SUCCESS')]);
    }
}
