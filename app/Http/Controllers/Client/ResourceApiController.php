<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Home\ZjmfFinanceApiController;
use App\Services\Client\ResourceApiReadModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ResourceApiController
{
    public function show(Request $request, ResourceApiReadModel $read): JsonResponse
    {
        if ($denied = $this->primary($request)) {
            return $denied;
        }

        return response()->json(['status' => 200, 'data' => $read->summary((int) $request->attributes->get('uid'))]);
    }

    public function update(Request $request): mixed
    {
        if ($denied = $this->primary($request)) {
            return $denied;
        }
        if (! in_array($request->input('api_open'), [0, 1, '0', '1'], true)) {
            return response()->json(['status' => 400, 'msg' => 'API 开关参数错误']);
        }
        if ((int) $request->input('api_open') === 1) {
            $state = app(ResourceApiReadModel::class)->summary((int) $request->attributes->get('uid'));
            if (! $state['eligible']) {
                return response()->json(['status' => 400, 'msg' => '请先满足 API 开通条件']);
            }
        }

        return app()->call([app(ZjmfFinanceApiController::class), 'apiOpen']);
    }

    public function reset(Request $request): mixed
    {
        if ($denied = $this->primary($request)) {
            return $denied;
        }
        $verification = secondVerifyResultHome('modify_api_pwd');
        if ((int) $verification['status'] !== 200) {
            return response()->json($verification);
        }

        return app()->call([app(ZjmfFinanceApiController::class), 'resetApiPwd']);
    }

    private function primary(Request $request): ?JsonResponse
    {
        return (int) $request->attributes->get('contactid') > 0
            ? response()->json(['status' => 403, 'msg' => '子账号无权读取或修改主账号 API 配置'], 403)
            : null;
    }
}
