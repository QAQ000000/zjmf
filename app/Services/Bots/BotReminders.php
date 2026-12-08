<?php

namespace App\Services\Bots;

use Illuminate\Support\Facades\DB;

final class BotReminders
{
    public function __construct(private readonly BotNotifications $notifications) {}

    public function run(?array $config = null): void
    {
        $this->notifications->attempt(function () use ($config): void {
            $settings = $config ?? DB::table('configuration')->whereIn('setting', [
                'cron_invoice_unpaid_email', 'cron_invoice_first_overdue_email',
                'cron_invoice_second_overdue_email', 'cron_invoice_third_overdue_email',
            ])->pluck('value', 'setting')->all();
            $start = now()->startOfDay()->timestamp;
            $upcoming = (int) ($settings['cron_invoice_unpaid_email'] ?? 0);
            if ($upcoming > 0) {
                $this->products($start + $upcoming * 86400);
            }
            foreach (['first', 'second', 'third'] as $stage) {
                $days = (int) ($settings['cron_invoice_'.$stage.'_overdue_email'] ?? 0);
                if ($days > 0) {
                    $this->invoices($stage, $start - $days * 86400);
                }
            }
        });
    }

    private function products(int $dueStart): void
    {
        DB::table('host')->whereIn('domainstatus', ['Active', 'Suspended'])
            ->whereNotIn('billingcycle', ['free', 'onetime', 'ontrial'])->whereBetween('nextduedate', [$dueStart, $dueStart + 86399])
            ->orderBy('id')->chunkById(100, function ($hosts): void {
                foreach ($hosts as $host) {
                    if (DB::table('cancel_requests')->where('relid', $host->id)->where('delete_time', 0)->exists()) {
                        continue;
                    }
                    app(BotPublisher::class)->publish('product', '产品到期续费提示(第二次)', 'invoice', (int) $host->id,
                        'client', (int) $host->uid, 'host:due:'.$host->id.':'.$host->nextduedate,
                        ['client_id' => (int) $host->uid, 'host_id' => (int) $host->id,
                            'expected_due' => (int) $host->nextduedate]);
                }
            });
    }

    private function invoices(string $stage, int $dueStart): void
    {
        $label = ['first' => '第一次', 'second' => '第二次', 'third' => '第三次'][$stage];
        DB::table('invoices')->where('status', 'Unpaid')->where('payment_status', '<>', 'Paid')->where('delete_time', 0)
            ->whereBetween('due_time', [$dueStart, $dueStart + 86399])->where('total', '>', 0)
            ->orderBy('id')->chunkById(100, function ($invoices) use ($label, $stage): void {
                $currencies = DB::table('clients as c')->leftJoin('currencies as cu', 'cu.id', '=', 'c.currency')
                    ->whereIn('c.id', $invoices->pluck('uid'))->get(['c.id', 'cu.prefix', 'cu.suffix'])->keyBy('id');
                $firstOrderIds = DB::table('orders')->whereIn('invoiceid', $invoices->pluck('id'))
                    ->selectRaw('MIN(id) AS id')->groupBy('invoiceid');
                $orders = DB::table('orders')->whereIn('id', $firstOrderIds)->get(['id', 'uid', 'invoiceid', 'create_time'])->keyBy('invoiceid');
                foreach ($invoices as $invoice) {
                    $invoice->bot_currency = $currencies[$invoice->uid] ?? null;
                    $order = $orders[$invoice->id] ?? null;
                    $invoice->bot_order = $order && (int) $order->uid === (int) $invoice->uid ? $order : null;
                    $context = $this->notifications->invoiceContext($invoice) + [
                        'expected_status' => 'Unpaid', 'expected_due' => (int) $invoice->due_time,
                    ];
                    app(BotPublisher::class)->publish('invoice', '订单未支付提示('.$label.')', 'invoice', (int) $invoice->id,
                        'client', (int) $invoice->uid, 'invoice:due:'.$invoice->id.':'.$invoice->due_time.':'.$stage, $context);
                }
            });
    }
}
