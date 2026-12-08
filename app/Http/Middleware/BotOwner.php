<?php

namespace App\Http\Middleware;

use App\Services\Bots\BotBindings;
use Closure;
use Illuminate\Http\Request;

final class BotOwner
{
    public function handle(Request $request, Closure $next, string $type)
    {
        $id = (int) $request->attributes->get($type === 'admin' ? 'admin_id' : 'uid', 0);
        if ($type === 'client' && ((int) $request->attributes->get('contactid', 0) !== 0
            || (int) $request->attributes->get('is_api', 0) !== 0)) {
            return response()->json(['status' => 403, 'msg' => '仅支持主账号管理机器人绑定']);
        }
        if (!BotBindings::activeOwner($type, $id)) return response()->json(['status' => 405, 'msg' => '请先登录']);
        $request->attributes->set('bot_owner_type', $type);
        $request->attributes->set('bot_owner_id', $id);
        return $next($request);
    }
}
