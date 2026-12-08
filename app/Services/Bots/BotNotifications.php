<?php

namespace App\Services\Bots;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class BotNotifications
{
    public function enabled(): bool
    {
        $key = 'bots.schema.'.DB::connection()->getDatabaseName().'.'.DB::connection()->getTablePrefix();
        $attributes = request()->attributes;
        if (!$attributes->has($key)) {
            $attributes->set($key, Schema::hasTable('bot_channels'));
        }
        return $attributes->get($key) && DB::table('bot_channels')->where('enabled', 1)->exists();
    }

    public function invoiceCreated(int $invoiceId): void
    {
        $this->attempt(function () use ($invoiceId): void {
            $invoice = $this->invoice($invoiceId);
            if (!$invoice || $invoice->status !== 'Unpaid' || bccomp((string) $invoice->total, '0', 2) <= 0) {
                return;
            }
            $this->publishInvoice($invoice, '账单已生成', 'invoice:created:'.$invoiceId);
        });
    }

    public function invoicePaid(int $invoiceId, int $paidTime): void
    {
        $this->attempt(function () use ($invoiceId, $paidTime): void {
            $invoice = $this->invoice($invoiceId);
            if (!$invoice || $invoice->type === 'combine' || $invoice->status !== 'Paid' || (int) $invoice->paid_time !== $paidTime) {
                return;
            }
            $occurrence = 'invoice:paid:'.$invoiceId.':'.$paidTime;
            $this->publishInvoice($invoice, '付款成功提醒', $occurrence);
            $context = $this->invoiceContext($invoice);
            if (!empty($context['order_id'])) {
                $this->admins('order', '【管理员】订单支付完成提示', 'invoice', $invoiceId, $occurrence, $context);
            }
        });
    }

    public function ticketCreated(int $ticketId, bool $createdByAdmin = false): void
    {
        $this->attempt(function () use ($ticketId, $createdByAdmin): void {
            $ticket = DB::table('ticket')->where('id', $ticketId)->first(['uid']);
            if (!$ticket || (int) $ticket->uid <= 0) {
                return;
            }
            $context = ['client_id' => (int) $ticket->uid, 'ticket_id' => $ticketId];
            $occurrence = 'ticket:created:'.$ticketId;
            $this->client('ticket', '工单创建成功', 'support', $ticketId, (int) $ticket->uid, $occurrence, $context);
            if (!$createdByAdmin) {
                $this->admins('ticket', '【管理员】新工单提示', 'support', $ticketId, $occurrence, $context);
            }
        });
    }

    public function ticketReplied(int $ticketId, int $replyId, bool $repliedByAdmin): void
    {
        $this->attempt(function () use ($ticketId, $replyId, $repliedByAdmin): void {
            $ticket = DB::table('ticket')->where('id', $ticketId)->first(['uid']);
            $reply = DB::table('ticket_reply')->where('id', $replyId)->where('tid', $ticketId)->first(['content', 'create_time']);
            if (!$ticket || !$reply || (int) $ticket->uid <= 0) {
                return;
            }
            $context = ['client_id' => (int) $ticket->uid, 'ticket_id' => $ticketId, 'reply_id' => $replyId,
                'variables' => ['{TICKET_REPLY}' => $reply->content, '{TICKET_REPLY_TIME}' => date('Y-m-d H:i:s', $reply->create_time)]];
            $occurrence = 'ticket:reply:'.$replyId;
            if ($repliedByAdmin) {
                $this->client('ticket', '工单已回复提醒', 'support', $ticketId, (int) $ticket->uid, $occurrence, $context);
            } else {
                $this->admins('ticket', '【管理员】工单回复提示', 'support', $ticketId, $occurrence, $context);
            }
        });
    }

    public function hostChanged(int $hostId, string $action, string $occurrence, array $before = []): void
    {
        $this->attempt(function () use ($hostId, $action, $occurrence, $before): void {
            $host = DB::table('host')->where('id', $hostId)->first();
            if (!$host || (isset($before['uid']) && (int) $before['uid'] !== (int) $host->uid)) {
                return;
            }
            $expected = ['created' => 'Active', 'suspended' => 'Suspended', 'unsuspended' => 'Active', 'terminated' => 'Deleted'];
            if ($action === 'created' && ($before['domainstatus'] ?? '') !== 'Pending') {
                return;
            }
            if (isset($expected[$action]) && ($host->domainstatus !== $expected[$action]
                || ($before['domainstatus'] ?? '') === $expected[$action])) {
                return;
            }
            $name = match ($action) {
                'created' => '产品开通成功', 'suspended' => 'Service_Suspension_Notification',
                'unsuspended' => 'Service_Unsuspension_Notification', 'terminated' => '产品终止通知',
                'renewed' => '产品续费成功', default => '',
            };
            if ($name === '') {
                return;
            }
            if ($action === 'suspended' && str_starts_with((string) $host->suspendreason, 'uncertifi-')) {
                $name = '未实名暂停提示';
            }
            if ($action === 'suspended' && ($before['bot_template_name'] ?? '') !== '') {
                $name = $before['bot_template_name'];
            }
            $context = ['client_id' => (int) $host->uid, 'host_id' => $hostId];
            if ($action === 'suspended') {
                $context['variables']['{DESCRIPTION}'] = explode('-', (string) $host->suspendreason, 2)[1] ?? '';
            }
            if ($action === 'created') {
                $occurrence = 'host:created:'.$hostId.':'.(int) $host->regdate;
                $templateId = (int) DB::table('products')->where('id', $host->productid)->value('welcome_email');
                if ($templateId > 0) {
                    $context['template_id'] = $templateId;
                }
            }
            if ($action === 'terminated') {
                $templateId = (int) DB::table('products')->where('id', $host->productid)->value('auto_terminate_email');
                if ($templateId > 0) {
                    $context['template_id'] = $templateId;
                }
            }
            $this->client('product', $name, 'product', $hostId, (int) $host->uid, $occurrence, $context);
        });
    }

    public function ticketClosed(int $ticketId, int $closedAt): void
    {
        $this->attempt(function () use ($ticketId, $closedAt): void {
            $ticket = DB::table('ticket')->where('id', $ticketId)->where('status', 4)->where('update_time', $closedAt)->first(['uid']);
            if (!$ticket || (int) $ticket->uid <= 0) {
                return;
            }
            $this->client('ticket', '工单自动关闭提醒', 'support', $ticketId, (int) $ticket->uid,
                'ticket:closed:'.$ticketId.':'.$closedAt, ['client_id' => (int) $ticket->uid, 'ticket_id' => $ticketId,
                    'variables' => ['{TICKET_REPLY_TIME}' => date('Y-m-d H:i:s', $closedAt)]]);
        });
    }

    public function hostCreateFailed(int $hostId, string $occurrence, string $reason): void
    {
        $this->attempt(function () use ($hostId, $occurrence, $reason): void {
            $host = DB::table('host')->where('id', $hostId)->first(['uid']);
            if ($host) {
                $this->admins('product', '【管理员】产品开通失败', 'product', $hostId, $occurrence,
                    ['client_id' => (int) $host->uid, 'host_id' => $hostId, 'variables' => ['{DESCRIPTION}' => $reason]]);
            }
        });
    }

    public function publishInvoice(object $invoice, string $templateName, string $occurrence): void
    {
        $this->client('invoice', $templateName, 'invoice', (int) $invoice->id, (int) $invoice->uid,
            $occurrence, $this->invoiceContext($invoice));
    }

    public function invoiceContext(object $invoice): array
    {
        $currency = property_exists($invoice, 'bot_currency') ? $invoice->bot_currency
            : DB::table('clients as c')->leftJoin('currencies as cu', 'cu.id', '=', 'c.currency')
                ->where('c.id', $invoice->uid)->first(['cu.prefix', 'cu.suffix']);
        $amount = ($currency->prefix ?? '').bcadd((string) $invoice->total, '0', 2).($currency->suffix ?? '');
        $context = ['client_id' => (int) $invoice->uid, 'invoice_id' => (int) $invoice->id, 'variables' => [
            '{INVOICE_ID}' => (string) $invoice->id, '{INVOICE_TOTAL_FEE}' => $amount,
            '{ORDER_TOTAL_FEE}' => $amount, '{INVOICE_PAID_TIME}' => !empty($invoice->paid_time) ? date('Y-m-d H:i:s', $invoice->paid_time) : '',
        ]];
        $order = property_exists($invoice, 'bot_order') ? $invoice->bot_order
            : DB::table('orders')->where('invoiceid', $invoice->id)->where('uid', $invoice->uid)->orderBy('id')->first(['id', 'create_time']);
        if ($order) {
            $context['order_id'] = (int) $order->id;
            $context['variables']['{ORDER_ID}'] = (string) $order->id;
            $context['variables']['{ORDER_CREATE_TIME}'] = !empty($order->create_time) ? date('Y-m-d H:i:s', $order->create_time) : '';
        }
        return $context;
    }

    public function attempt(callable $operation): void
    {
        try {
            if ($this->enabled()) {
                $operation();
            }
        } catch (Throwable $error) {
            report($error);
        }
    }

    private function invoice(int $id): ?object
    {
        return DB::table('invoices')->where('id', $id)->where('delete_time', 0)->first();
    }

    private function client(string $category, string $name, string $type, int $relid, int $uid, string $occurrence, array $context): void
    {
        app(BotPublisher::class)->publish($category, $name, $type, $relid, 'client', $uid, $occurrence, $context);
    }

    public function admins(string $category, string $name, string $type, int $relid, string $occurrence, array $context): void
    {
        DB::table('user as u')->where('u.user_type', 1)->where('u.user_status', 1)
            ->whereExists(static fn ($query) => $query->selectRaw('1')->from('bot_bindings as b')
                ->join('bot_channels as c', 'c.id', '=', 'b.channel_id')->whereColumn('b.owner_id', 'u.id')
                ->where('b.owner_type', 'admin')->where('b.enabled', 1)->where('c.enabled', 1))
            ->select('u.id')->chunkById(100, function ($admins) use ($category, $name, $type, $relid, $occurrence, $context): void {
            foreach ($admins as $admin) {
                app(BotPublisher::class)->publish($category, $name, $type, $relid, 'admin', (int) $admin->id, $occurrence, $context);
            }
        }, 'u.id', 'id');
    }
}
