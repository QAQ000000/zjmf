<?php

namespace App\Services\AgentIntegration\Business;

use app\admin\model\TicketDepartmentAdminModel;
use App\Services\Tickets\Admin\TicketNotes;
use App\Support\AdminClientScope;
use Illuminate\Support\Facades\DB;

final class AgentTicketNotes
{
    public function add(object $credential, array $admin, array $input, string $ip, string $requestId): array
    {
        $ticketId = $input['ticket_id'];
        $key = ['credential_id' => $credential->id, 'key_hash' => hash('sha256', $input['idempotency_key'])];
        $payloadHash = hash('sha256', $ticketId.'|'.$input['content']);

        return DB::transaction(static function () use ($credential, $admin, $input, $ip, $requestId, $ticketId, $key, $payloadHash): array {
            $ticket = DB::table('ticket')->where('id', $ticketId)->where('merged_ticket_id', 0)
                ->lockForUpdate()->first(['uid', 'dptid']);
            if (!$ticket || !(new TicketDepartmentAdminModel)->check($ticket->dptid, (int) $admin['id'])
                || !AdminClientScope::allowsClientIds($admin, [(int) $ticket->uid], lock: true)) {
                throw new ToolFailure('not_found', '工单不存在或不在授权范围内。');
            }

            $operations = DB::table('agent_operations');
            $operations->insertOrIgnore($key + ['payload_hash' => $payloadHash, 'ticket_id' => $ticketId, 'created_at' => time()]);
            $operation = $operations->where($key)->lockForUpdate()->first();
            if (!hash_equals($operation->payload_hash, $payloadHash)) {
                throw new ToolFailure('idempotency_conflict', '此幂等键已用于不同的备注。');
            }

            $replayed = $operation->note_id !== null;
            $noteId = $operation->note_id;
            if (!$replayed) {
                // The legacy editor expects HTML. The wrapper keeps entity-encoded text literal.
                $html = '<p>'.nl2br(e($input['content']), false).'</p>';
                $noteId = TicketNotes::append($ticketId, $admin['user_login'], $html);
                DB::table('agent_operations')->where($key)->update(['note_id' => $noteId]);
            }
            DB::table('agent_audit')->insert([
                'credential_id' => $credential->id, 'admin_id' => $admin['id'], 'tool' => 'add_ticket_note',
                'resource_id' => $ticketId, 'ip' => $ip, 'outcome' => $replayed ? 'replayed' : 'success',
                'request_id' => $requestId, 'created_at' => time(),
            ]);

            return ['ticket_id' => $ticketId, 'note_id' => (int) $noteId, 'replayed' => $replayed];
        }, 3);
    }
}
