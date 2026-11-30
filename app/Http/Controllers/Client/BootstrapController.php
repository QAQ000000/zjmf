<?php

namespace App\Http\Controllers\Client;

use App\Services\Client\ClientBootstrap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

final class BootstrapController
{
    public function show(Request $request, ClientBootstrap $bootstrap): JsonResponse
    {
        return response()->json(['status' => 200, 'data' => $bootstrap->data($request)]);
    }

    public function logout(Request $request): JsonResponse
    {
        Cache::forget('client_user_login_token_'.$request->bearerToken());

        return response()->json(['status' => 200, 'msg' => '已退出登录']);
    }
}
