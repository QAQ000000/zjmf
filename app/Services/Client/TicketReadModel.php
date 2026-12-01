<?php

namespace App\Services\Client;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

final class TicketReadModel
{
    public function listing(int $uid, int $page, int $limit): array
    {
        $query = $this->query($uid);
        $total = (clone $query)->count();
        $statuses = $this->statuses();
        $status = db_alias('t.status');
        $list = $query->orderByRaw("CASE WHEN {$status} = 4 THEN 2 WHEN {$status} = 1 THEN 1 ELSE 0 END")
            ->orderByDesc('t.last_reply_time')->orderByDesc('t.id')->forPage($page, $limit)
            ->get(['t.id', 't.tid', 't.host_id', 't.title', 't.status', 't.priority', 't.create_time', 't.last_reply_time', 'd.name as department_name'])
            ->map(static function ($row) use ($statuses) {
                $record = (array) $row;
                $record['status_label'] = $statuses[$row->status]['title'] ?? '';
                $record['status_color'] = $statuses[$row->status]['color'] ?? '';

                return $record;
            })->all();

        return ['list' => $list, 'total' => $total, 'page' => $page, 'limit' => $limit];
    }

    public function page(int $uid): array
    {
        $departments = DB::table('ticket_department')->where('hidden', 0)->orderBy('order')->orderBy('id')->get(['id', 'name']);
        $fields = DB::table('customfields')->where('type', 'ticket')->where('adminonly', 0)->whereIn('relid', $departments->pluck('id')->all())
            ->get(['id', 'relid', 'fieldname as name', 'fieldtype as type', 'fieldoptions as options', 'description', 'regexpr', 'required'])
            ->map(static function ($row) {
                $field = (array) $row;
                if ($field['type'] === 'dropdown') {
                    $field['options'] = explode(',', (string) $field['options']);
                }

                return $field;
            })->groupBy('relid');
        $departments = $departments->map(static function ($row) use ($fields) {
            return ['id' => $row->id, 'name' => $row->name, 'custom_fields' => $fields->get($row->id, collect())->values()->all()];
        })->all();
        $hosts = DB::table('host as h')->leftJoin('products as p', 'p.id', '=', 'h.productid')->where('h.uid', $uid)
            ->whereIn('h.domainstatus', ['Pending', 'Active', 'Suspended'])
            ->get(['h.id', 'h.domain as name', 'h.dedicatedip as ip', 'h.domainstatus as status', 'p.name as product_name'])
            ->map(static fn ($row) => (array) $row)->all();

        return ['host' => $hosts, 'priority' => ['high', 'medium', 'low'], 'department' => $departments];
    }

    public function owned(int $uid, int $id): array
    {
        $ticket = $this->query($uid)->where('t.id', $id)->first(['t.*', 'd.name as department_name', 'd.feedback_request']);
        if ($ticket === null) {
            throw new HttpResponseException(response()->json(['status' => 404, 'msg' => '工单不存在'], 404));
        }

        return (array) $ticket;
    }

    public function detail(int $uid, int $id): array
    {
        $ticket = $this->owned($uid, $id);
        DB::table('ticket')->where('uid', $uid)->where('id', $id)->update(['client_unread' => 0]);
        $statuses = $this->statuses();
        $public = array_intersect_key($ticket, array_flip(['id', 'tid', 'title', 'content', 'status', 'priority', 'host_id', 'dptid', 'department_name', 'create_time', 'last_reply_time']));
        $public['content'] = $this->content((string) $ticket['content']);
        $public['status_label'] = $statuses[$ticket['status']]['title'] ?? '';
        $public['status_color'] = $statuses[$ticket['status']]['color'] ?? '';
        $public['attachments'] = $this->attachments($id, (string) $ticket['attachment']);
        $merged = DB::table('ticket')->where('merged_ticket_id', $id)->where('uid', $uid)->get(['id', 'content', 'attachment', 'create_time', 'name']);
        $ids = [$id, ...$merged->pluck('id')->all()];
        $replies = DB::table('ticket_reply as r')->leftJoin('user as u', 'u.id', '=', 'r.admin_id')
            ->whereIn('r.tid', $ids)->orderBy('r.create_time')->orderBy('r.id')
            ->get(['r.id', 'r.tid', 'r.uid', 'r.content', 'r.attachment', 'r.create_time', 'r.admin_id', 'r.admin', 'r.star', 'u.user_nickname'])
            ->map(function ($row) use ($id, $ticket) {
                return ['id' => $row->id, 'content' => $this->content((string) $row->content), 'create_time' => $row->create_time,
                    'author' => $row->admin_id ? ($row->user_nickname ?: $row->admin) : $ticket['name'],
                    'user_type' => $row->admin_id ? 'admin' : 'user', 'star' => $row->star,
                    'attachments' => $this->attachments($id, (string) $row->attachment)];
            })->all();
        foreach ($merged as $entry) {
            $replies[] = ['id' => $entry->id, 'content' => $this->content((string) $entry->content), 'create_time' => $entry->create_time,
                'author' => $entry->name, 'user_type' => 'user', 'star' => 0, 'attachments' => $this->attachments($id, (string) $entry->attachment)];
        }
        usort($replies, static fn ($a, $b) => [$a['create_time'], $a['id']] <=> [$b['create_time'], $b['id']]);

        return ['ticket' => $public, 'replies' => $replies, 'evaluate' => (bool) $ticket['feedback_request']];
    }

    public function attachments(int $id, string $files): array
    {
        $attachments = [];
        foreach (array_filter(explode(',', $files)) as $file) {
            $parts = explode('^', $file);
            $attachments[] = ['name' => end($parts), 'filename' => $file,
                'url' => '/v1/client/tickets/'.$id.'/attachments/'.rawurlencode($file)];
        }

        return $attachments;
    }

    private function query(int $uid): Builder
    {
        return DB::table('ticket as t')->join('ticket_department as d', 'd.id', '=', 't.dptid')
            ->where('t.uid', $uid)->where('t.merged_ticket_id', 0)->where('d.hidden', 0);
    }

    private function statuses(): array
    {
        return DB::table('ticket_status')->get(['id', 'title', 'color'])->map(static fn ($row) => (array) $row)->keyBy('id')->all();
    }

    private function content(string $value): string
    {
        return htmlspecialchars_decode(htmlspecialchars_decode($value, ENT_QUOTES), ENT_QUOTES);
    }
}
