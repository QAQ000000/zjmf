<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\OpenApi\HostController;
use App\Services\Client\ModulePanel;
use App\Services\Logic\ClientHostDetails;
use Illuminate\Http\Request;

final class ModulePanelController
{
    public function show(Request $request, int $id, ModulePanel $panel): mixed
    {
        $key = $request->query('key');
        if (! is_string($key) || preg_match('/^[a-zA-Z0-9_-]{1,80}$/D', $key) !== 1) {
            return response()->json(['status' => 400, 'msg' => '模块区域参数无效']);
        }
        $uid = (int) $request->attributes->get('uid');
        $host = ClientHostDetails::operationHost($request, $id);
        if ($host === null || $host['domainstatus'] !== 'Active') {
            return response()->json(['status' => 404, 'msg' => '服务不存在或未启用'], 404);
        }
        // Both the route and native input must agree; legacy param() otherwise prioritizes input id.
        $request->query->remove('id');
        $request->query->remove('nat');
        $request->merge(['id' => $id, 'key' => $key]);
        $controller = app(HostController::class);
        $response = $controller->module();
        $data = is_array($response) ? $response : $response->getData(true);
        $allowed = array_filter(is_array($data['data'] ?? null) ? $data['data'] : [], static fn ($row) => is_array($row) && ($row['type'] ?? null) === 'custom' && ($row['function'] ?? null) === $key);
        if (($data['status'] ?? 400) !== 200 || $allowed === []) {
            return response()->json(['status' => 403, 'msg' => '此服务未开放该模块区域'], 403);
        }
        $html = $controller->custom()->getContent();
        if (! ClientHostDetails::stillOwned($id, $uid)) {
            return response()->json(['status' => 404, 'msg' => '服务已不可用'], 404);
        }
        if (trim($html) === '') {
            return response()->json(['status' => 404, 'msg' => '该模块未交付可用的展示模板'], 404);
        }

        return response()->json(['status' => 200, 'data' => ['document' => $panel->document($html, (string) $request->bearerToken()),
            'read_only' => true, 'notice' => '此区域为旧模块的隔离只读预览。快照、网络规则等插件交互尚需专用接口适配。']]);
    }
}
