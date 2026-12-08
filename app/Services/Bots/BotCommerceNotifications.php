<?php

namespace App\Services\Bots;

use Illuminate\Support\Facades\DB;

final class BotCommerceNotifications
{
    public function __construct(private readonly BotNotifications $notifications) {}

    public function orderCreated(int $hostId): void
    {
        $this->notifications->attempt(function () use ($hostId): void {
            $host = DB::table('host')->where('id', $hostId)->first();
            $order = $host ? DB::table('orders')->where('id', $host->orderid)->where('uid', $host->uid)->first() : null;
            if (!$order || $host->billingcycle === 'free' || bccomp((string) $order->amount, '0', 2) <= 0) {
                return;
            }
            $context = ['client_id' => (int) $host->uid, 'host_id' => $hostId, 'order_id' => (int) $order->id];
            if ($order->invoiceid > 0) {
                $invoice = DB::table('invoices')->where('id', $order->invoiceid)->where('uid', $host->uid)->first();
                if (!$invoice) {
                    return;
                }
                $context += $this->notifications->invoiceContext($invoice);
            }
            $context['variables']['{ORDER_TOTAL_FEE}'] = $this->money((string) $order->amount,
                (int) DB::table('clients')->where('id', $host->uid)->value('currency'));
            $context['variables']['{ORDER_ID}'] = (string) $order->id;
            $context['variables']['{ORDER_CREATE_TIME}'] = $order->create_time > 0 ? date('Y-m-d H:i:s', $order->create_time) : '';
            $occurrence = 'order:created:'.$order->id.':'.$hostId;
            app(BotPublisher::class)->publish('invoice', '新订单通知', 'product', $hostId, 'client', (int) $host->uid,
                $occurrence, $context + ['template_type' => 'invoice']);
            $this->notifications->admins('order', '【管理员】新订单通知', 'product', $hostId, $occurrence,
                $context + ['template_type' => 'invoice']);
        });
    }

    public function invoiceRefunded(int $refundId): void
    {
        $this->notifications->attempt(function () use ($refundId): void {
            $refund = DB::table('accounts')->where('id', $refundId)->where('refund', '>', 0)->where('delete_time', 0)->first();
            $invoice = $refund ? DB::table('invoices')->where('id', $refund->invoice_id)
                ->where('uid', $refund->uid)->where('delete_time', 0)->first() : null;
            if (!$invoice || bccomp((string) $refund->amount_out, '0', 2) <= 0) {
                return;
            }
            $context = $this->notifications->invoiceContext($invoice);
            $context['refund_id'] = $refundId;
            $amount = $this->money((string) $refund->amount_out, (int) $refund->currency);
            $context['variables']['{REFUND_AMOUNT}'] = $amount;
            $context['variables']['{ORDER_TOTAL_FEE}'] = $amount;
            app(BotPublisher::class)->publish('invoice', '账单退款提醒', 'invoice', (int) $invoice->id,
                'client', (int) $invoice->uid, 'invoice:refund:'.$refundId, $context);
        });
    }

    public function upgradeCompleted(int $upgradeId, int $hostId): void
    {
        $this->notifications->attempt(function () use ($upgradeId, $hostId): void {
            $upgrade = DB::table('upgrades')->where('id', $upgradeId)->where('relid', $hostId)
                ->where('paid', 'Y')->where('status', 'Completed')->first();
            $host = DB::table('host')->where('id', $hostId)->first(['uid', 'productid']);
            if (!$upgrade || !$host || (int) $upgrade->uid !== (int) $host->uid) {
                return;
            }
            $context = ['client_id' => (int) $host->uid, 'host_id' => $hostId, 'upgrade_id' => $upgradeId];
            $templateId = (int) DB::table('products')->where('id', $host->productid)->value('upgrade_email');
            if ($templateId > 0) {
                $context['template_id'] = $templateId;
            }
            app(BotPublisher::class)->publish('product', '产品升降级成功', 'product', $hostId,
                'client', (int) $host->uid, 'host:upgrade:'.$upgradeId, $context);
        });
    }

    private function money(string $amount, int $currencyId): string
    {
        $currency = DB::table('currencies')->where('id', $currencyId)->first(['prefix', 'suffix']);
        return ($currency->prefix ?? '').bcadd($amount, '0', 2).($currency->suffix ?? '');
    }
}
