<?php

namespace App\Http\Controllers\Admin;

use App\Services\System\RuntimeStatus;
use App\Services\System\RuntimeStatusMenu;
use Illuminate\Http\JsonResponse;
use Throwable;

final class RuntimeStatusController extends AdminBaseController
{
    public function index(RuntimeStatus $runtime): JsonResponse
    {
        return response()->json(['status' => 200, 'data' => $runtime->read() + [
            'can_refresh' => cmf_auth_check((int) session('ADMIN_ID'), RuntimeStatusMenu::REFRESH),
        ]]);
    }

    public function refresh(): JsonResponse
    {
        try {
            cmf_clear_cache();
        } catch (Throwable $error) {
            report($error);

            return response()->json(['status' => 400, 'msg' => '刷新站点缓存失败，请稍后重试']);
        }

        return response()->json(['status' => 200, 'msg' => '站点缓存已刷新']);
    }
}
