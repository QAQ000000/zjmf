<?php

namespace App\Http\Controllers\Admin;

use App\Services\Bots\BotTemplates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class BotTemplatesController extends AdminBaseController
{
    protected function checkAccess($userId, ?string $action = null)
    {
        $method = in_array($action ?? $this->request->action(), ['show', 'preview'], true) ? 'editTemplate' : 'editTemplatePost';

        return cmf_auth_check((int) $userId, 'app\\admin\\controller\\EmailTemplatecontroller::'.$method);
    }

    public function show(int $id, BotTemplates $templates)
    {
        $row = $this->template($id);

        return response()->json(['status' => 200, 'data' => [
            'id' => $row->id, 'subject' => $row->subject, 'bot_message' => $row->bot_message ?? '',
            'bot_disabled' => (bool) ($row->bot_disabled ?? false), 'preview' => $templates->preview($row),
            'variables' => $templates->variables($row->type),
        ]]);
    }

    public function save(int $id, Request $request)
    {
        $data = $request->validate(['bot_message' => ['present', 'string', 'max:60000'],
            'bot_disabled' => ['required', 'boolean']]);
        $this->template($id);
        abort_unless(Schema::hasColumns('email_templates', ['bot_message', 'bot_disabled']), 409, '请先升级数据库');
        DB::table('email_templates')->where('id', $id)->update($data + ['update_time' => time()]);
        active_log_final('修改机器人通知格式，模板 #'.$id);

        return response()->json(['status' => 200]);
    }

    public function preview(int $id, Request $request, BotTemplates $templates)
    {
        $data = $request->validate(['bot_message' => ['present', 'string', 'max:60000']]);

        return response()->json(['status' => 200, 'data' => [
            'text' => $templates->preview($this->template($id), $data['bot_message']),
        ]]);
    }

    private function template(int $id): object
    {
        $row = DB::table('email_templates')->where('id', $id)->first();
        abort_if($row === null, 404, '模板不存在');

        return $row;
    }
}
