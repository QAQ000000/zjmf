<?php

namespace App\Services\Bots;

use App\Support\AdminAccess;
use App\Support\AdminClientScope;
use Illuminate\Support\Facades\DB;

final class BotAudience
{
    public function allows(string $ownerType, int $ownerId, string $category, array $context): bool
    {
        if ($ownerId <= 0 || !in_array($ownerType, ['client', 'admin'], true)) {
            return false;
        }
        $uid = (int) ($context['client_id'] ?? 0);
        $client = $uid > 0 ? DB::table('clients')->where('id', $uid)->first() : null;
        if ($ownerType === 'client') {
            $client = $client ?? DB::table('clients')->where('id', $ownerId)->first();
            return $client && (int) $client->id === $ownerId && (int) $client->status === 1
                && $this->ownsContext($ownerId, $context);
        }

        $admin = DB::table('user')->where('id', $ownerId)->where('user_type', 1)->where('user_status', 1)->first();
        if ($category === 'test') {
            return $admin !== null;
        }
        if ($category === 'security') {
            return $admin !== null && (int) ($context['admin_id'] ?? 0) === $ownerId && $uid === 0;
        }
        if (!$admin || !$client || !AdminClientScope::allows((array) $admin, (array) $client)
            || !$this->ownsContext((int) $client->id, $context)) {
            return false;
        }
        $action = match ($category) {
            'order' => 'OrderController::read',
            'ticket' => 'TicketController::ticketDetail',
            'product' => 'ClientsServicesController::index',
            default => '',
        };
        if ($action === '' || !AdminAccess::allows($ownerId, 'app\\admin\\controller\\'.$action)) {
            return false;
        }
        if ($category !== 'ticket') {
            return true;
        }
        $ticket = DB::table('ticket')->where('id', (int) ($context['ticket_id'] ?? 0))->first(['dptid']);
        return $ticket && DB::table('ticket_department_admin')->where('admin_id', $ownerId)
            ->where('dptid', $ticket->dptid)->exists()
            && (empty($admin->only_oneself_notice) || (int) $client->sale_id === $ownerId);
    }

    private function ownsContext(int $uid, array $context): bool
    {
        foreach (['invoice_id' => 'invoices', 'host_id' => 'host', 'ticket_id' => 'ticket', 'order_id' => 'orders'] as $key => $table) {
            if (!empty($context[$key])) {
                $query = DB::table($table)->where('id', (int) $context[$key])->where('uid', $uid);
                if ($table === 'invoices') {
                    $query->where('delete_time', 0);
                }
                if (!$query->exists()) {
                    return false;
                }
            }
        }
        if (!empty($context['reply_id']) && !DB::table('ticket_reply')->where('id', (int) $context['reply_id'])
            ->where('tid', (int) ($context['ticket_id'] ?? 0))->exists()) {
            return false;
        }
        if (!empty($context['refund_id']) && !DB::table('accounts')->where('id', (int) $context['refund_id'])
            ->where('uid', $uid)->where('invoice_id', (int) ($context['invoice_id'] ?? 0))
            ->where('refund', '>', 0)->where('delete_time', 0)->exists()) {
            return false;
        }
        if (!empty($context['upgrade_id']) && !DB::table('upgrades')->where('id', (int) $context['upgrade_id'])
            ->where('uid', $uid)->where('relid', (int) ($context['host_id'] ?? 0))
            ->where('paid', 'Y')->where('status', 'Completed')->exists()) {
            return false;
        }
        if (isset($context['expected_due'])) {
            if (!empty($context['invoice_id'])) {
                $current = DB::table('invoices')->where('id', (int) $context['invoice_id'])
                    ->where('due_time', (int) $context['expected_due'])->where('status', 'Unpaid')
                    ->where('payment_status', '<>', 'Paid')->where('delete_time', 0)->exists();
            } else {
                $current = DB::table('host')->where('id', (int) ($context['host_id'] ?? 0))
                    ->where('nextduedate', (int) $context['expected_due'])->whereIn('domainstatus', ['Active', 'Suspended'])->exists();
            }
            if (!$current) {
                return false;
            }
        }
        return true;
    }
}
