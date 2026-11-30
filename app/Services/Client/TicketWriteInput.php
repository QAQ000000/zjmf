<?php

namespace App\Services\Client;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Validate the new JSON contract before entering the existing ticket delivery workflow. */
final class TicketWriteInput
{
    public function create(Request $request): array
    {
        $data = $request->only(['department_id', 'host_id', 'title', 'content', 'priority', 'attachment', 'custom_fields']);
        $validator = validator($data, [
            'department_id' => 'required|integer|min:1', 'host_id' => 'sometimes|integer|min:0',
            'title' => 'required|string|max:255', 'content' => 'required|string|max:10000',
            'priority' => 'sometimes|in:high,medium,low', 'custom_fields' => 'sometimes|array',
        ]);
        if ($validator->fails()) {
            $this->invalid($validator->errors()->first());
        }
        $uid = (int) $request->attributes->get('uid');
        $hostId = (int) ($data['host_id'] ?? 0);
        if ($hostId > 0 && ! DB::table('host')->where('uid', $uid)->where('id', $hostId)->exists()) {
            $this->invalid('产品不存在');
        }
        $fields = $data['custom_fields'] ?? [];
        $definitions = DB::table('customfields')->where('type', 'ticket')->where('relid', $data['department_id'])->where('adminonly', 0)->get();
        if (array_diff(array_map('strval', array_keys($fields)), array_map('strval', $definitions->pluck('id')->all()))) {
            $this->invalid('自定义字段不存在');
        }
        foreach ($definitions as $field) {
            $value = $fields[$field->id] ?? '';
            if ($value !== null && ! is_scalar($value)) {
                $this->invalid('自定义字段格式错误');
            }
            $value = (string) ($value ?? '');
            if ($field->required && $value === '') {
                $this->invalid($field->fieldname.'不能为空');
            }
            if ($value !== '' && (string) $field->regexpr !== '' && @preg_match('/'.str_replace('/', '\\/', (string) $field->regexpr).'/', $value) !== 1) {
                $this->invalid($field->fieldname.'格式错误');
            }
            if ($value !== '' && $field->fieldtype === 'dropdown' && ! in_array($value, explode(',', $field->fieldoptions), true)) {
                $this->invalid($field->fieldname.'选项错误');
            }
        }
        foreach ($fields as $value) {
            if ($value !== null && ! is_scalar($value)) {
                $this->invalid('自定义字段格式错误');
            }
        }
        $attachments = $this->attachments($uid, $data['attachment'] ?? []);

        return ['dptid' => (int) $data['department_id'], 'hostid' => $hostId, 'service' => $hostId, 'id' => $hostId,
            'priority' => $data['priority'] ?? 'medium', 'select' => '中', 'title' => $data['title'],
            'content' => $data['content'], 'attachment' => $attachments, 'customfield' => $fields];
    }

    public function reply(Request $request, array $ticket): array
    {
        $validator = validator($request->only('content'), ['content' => 'required|string|max:10000']);
        if ($validator->fails()) {
            $this->invalid($validator->errors()->first());
        }

        return ['tid' => (string) $ticket['tid'], 'content' => $request->input('content'),
            'attachment' => $this->attachments((int) $request->attributes->get('uid'), $request->input('attachment', []))];
    }

    public function forget(int $uid, array $attachments): void
    {
        foreach ($attachments as $filename) {
            Cache::forget($this->receiptKey($uid, $filename));
        }
    }

    public function receipt(int $uid, string $filename): void
    {
        Cache::put($this->receiptKey($uid, $filename), $uid, 3600);
    }

    private function attachments(int $uid, mixed $attachments): array
    {
        if ($attachments === null || $attachments === '') {
            return [];
        }
        if (! is_array($attachments) || count($attachments) > 10) {
            $this->invalid('附件格式错误');
        }
        foreach ($attachments as $filename) {
            if (! is_string($filename) || $filename === '' || basename(str_replace('\\', '/', $filename)) !== $filename
                || str_contains($filename, ',') || preg_match('/[\x00-\x1f\x7f]/', $filename)
                || Cache::get($this->receiptKey($uid, $filename)) !== $uid) {
                $this->invalid('附件不存在或已过期，请重新上传');
            }
        }

        return array_values(array_unique($attachments));
    }

    private function receiptKey(int $uid, string $filename): string
    {
        return 'client_spa_ticket_upload_'.$uid.'_'.hash('sha256', $filename);
    }

    private function invalid(string $message): never
    {
        throw new HttpResponseException(response()->json(['status' => 406, 'msg' => $message]));
    }
}
