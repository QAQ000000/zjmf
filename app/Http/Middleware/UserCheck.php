<?php

namespace App\Http\Middleware;

use App\Support\ThinkDbBridge;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UserCheck extends Check
{
    public function handle(Request $request, Closure $next): Response
    {
        if (function_exists('sessionInit')) {
            sessionInit();
        }
        $sessionAdminId = session('ADMIN_ID');

        if ($request->isMethod('OPTIONS')) {
            return response('', 204);
        }

        $res = $this->checkToken($request);
        if (($res['status'] ?? 0) === 1001) {
            $this->attachUserToRequest($request, $res);

            $clientStatus = ThinkDbBridge::name('clients')->where('id', $res['id'])->value('status');
            if ($res['id'] && $clientStatus != 1 && !$sessionAdminId) {
                if (function_exists('userUnsetCookie')) {
                    userUnsetCookie();
                }
                if ($request->ajax() || $request->expectsJson()) {
                    return response()->json(['status' => 400, 'msg' => '该帐号已停用/关闭，请联系管理员处理']);
                }
                return redirect('/login?forceLogout=1');
            }

            if (function_exists('hook')) {
                hook('user_action_log');
            }
            return $next($request);
        }

        $request->uid = 0;
        $request->uname = '';
        $request->attributes->set('uid', 0);
        $request->attributes->set('uname', '');

        return $next($request);
    }
}
