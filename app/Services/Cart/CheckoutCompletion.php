<?php

namespace App\Services\Cart;

use App\Services\Logic\Invoices;
use App\Services\Logic\Sms;
use App\Support\ThinkDbBridge;
use app\queue\job\AutoCreate;
use app\queue\job\SendMail;
use app\queue\job\SendSms;
use Throwable;

final class CheckoutCompletion
{
    public function run(array $order, int|float|string $total, array $items, bool $homeSmsFormat): string
    {
        $deferred = [];
        $url = '';
        if ($total != 0) {
            $this->attempt(function () use ($order, $items, $homeSmsFormat, &$deferred): void {
                $this->notify($order['hosts'], $items, $homeSmsFormat, $deferred);
            });
        }

        $this->provision($order['create_after_order'], $deferred);
        $this->attempt(static fn () => hook('shopping_cart_settle', [
            'orderid' => $order['order_id'],
            'total' => $total,
            'invoiceid' => (int) $order['invoice_id'],
            'hostid' => array_column($order['hosts'], 'hid'),
        ]));

        if ($total == 0) {
            $invoiceId = $order['invoice_id'];
            if ($invoiceId) {
                $invoices = new Invoices();
                ThinkDbBridge::transaction(static function () use ($invoiceId, $invoices): void {
                    ThinkDbBridge::name('invoices')->where('id', $invoiceId)
                        ->update(['status' => 'Paid', 'payment_status' => 'Paid', 'paid_time' => time()]);
                    $invoices->recordPaidInvoiceDispatch($invoiceId);
                });
                $this->attempt(static fn () => $invoices->processPaidInvoice($invoiceId));
                $url = ThinkDbBridge::name('invoices')->where('id', $invoiceId)->value('url') ?: '';
            } else {
                $this->provision($order['create_after_payment'], $deferred);
            }
        }

        if ($deferred) {
            $this->attempt(static fn () => asyncCurlMulti($deferred));
        }
        return $url;
    }

    private function notify(array $hosts, array $items, bool $homeSmsFormat, array &$deferred): void
    {
        $useMailQueue = (bool) configuration('shd_allow_email_send_queue');
        foreach ($hosts as $host) {
            if ($host['billingcycle'] === 'free') {
                continue;
            }
            $message = ['relid' => $host['hid'], 'type' => 'invoice', 'sync' => true, 'ip' => get_client_ip6()];
            $adminMessage = $message + ['name' => '【管理员】新订单通知', 'admin' => true];
            $this->dispatch(SendMail::class, $useMailQueue, 'async', $adminMessage, $deferred);
            foreach (getReceiveAdmin() as $admin) {
                $this->dispatch(SendMail::class, $useMailQueue, 'async', $adminMessage + ['adminid' => $admin['id']], $deferred);
            }
            $this->dispatch(SendMail::class, $useMailQueue, 'async', $message + ['name' => '新订单通知', 'admin' => false], $deferred);
        }

        $template = array_column(config('message_template_type'), 'id', 'name')['new_order_notice'] ?? null;
        $useSmsQueue = (bool) configuration('shd_allow_sms_send_queue');
        if ($template === null) {
            return;
        }
        foreach ($items as $item) {
            if ($item['billingcycle'] === 'free') {
                continue;
            }
            $client = check_type_is_use($template, $item['uid'], new Sms());
            if (!$client) {
                continue;
            }
            $params = [
                'product_name' => ThinkDbBridge::name('products')->where('id', $item['productid'])->value('name'),
                'product_binlly_cycle' => config('billing_cycle')[$item['billingcycle']] ?? '',
                'product_price' => $item['amount'],
                'order_create_time' => date('Y-m-d H:i:s', $item['create_time']),
            ];
            $code = (string) $client['phone_code'];
            $number = (string) $client['phonenumber'];
            $phone = $homeSmsFormat ? $this->homeSmsPhone($code, $number) : $code.$number;
            $message = [
                'name' => $template, 'phone' => $phone, 'params' => json_encode($params),
                'sync' => false, 'uid' => $item['uid'], 'delay_time' => 0, 'is_market' => false,
            ];
            $this->dispatch(SendSms::class, $useSmsQueue, 'async_sms', $message, $deferred);
        }
    }

    private function homeSmsPhone(string $code, string $number): string
    {
        return in_array($code, ['+86', '86'], true)
            ? $number
            : (str_starts_with($code, '+') ? substr($code, 1) : $code).'-'.$number;
    }

    private function provision(array $hosts, array &$deferred): void
    {
        if (!$hosts) {
            return;
        }
        $useQueue = (bool) configuration('shd_allow_auto_create_queue');
        foreach ($hosts as $hostId) {
            $this->dispatch(AutoCreate::class, $useQueue, 'async_create', ['hid' => $hostId, 'ip' => get_client_ip6()], $deferred);
        }
    }

    private function dispatch(string $job, bool $useQueue, string $asyncRoute, array $data, array &$deferred): void
    {
        if ($useQueue) {
            $this->attempt(static fn () => $job::push($data));
        } else {
            $deferred[] = ['url' => $asyncRoute, 'data' => $data];
        }
    }

    private function attempt(callable $effect): void
    {
        try {
            $effect();
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
