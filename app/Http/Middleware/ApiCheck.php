<?php

namespace App\Http\Middleware;

use App\Support\ThinkDbBridge;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApiCheck
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) $request->header('authorization', '');
        if ($token === '') {
            return response()->json(['status' => 400, 'msg' => '请输入用户名密码']);
        }

        $parts = explode(' ', $token);
        $raw = count($parts) > 1 ? ($parts[1] ?? '') : ($parts[0] ?? '');
        $decoded = base64_decode($raw, true);
        if ($decoded === false || !str_contains($decoded, ':')) {
            return response()->json(['status' => 400, 'msg' => '参数错误']);
        }

        $pos = strpos($decoded, ':');
        $username = substr($decoded, 0, $pos);
        $password = substr($decoded, $pos + 1);

        $api = ThinkDbBridge::name('api')
            ->where('username', $username)
            ->where('password', md5($password))
            ->find();

        if (empty($api)) {
            return response()->json(['status' => 400, 'msg' => '账号或密码错误']);
        }

        $allowedIps = array_filter(array_map('trim', explode(',', (string) ($api['ip'] ?? ''))));
        $clientIp = function_exists('get_client_ip') ? get_client_ip() : $request->ip();
        if (!empty($allowedIps) && !in_array($clientIp, $allowedIps, true)) {
            return response()->json(['status' => 400, 'msg' => '当前IP不允许访问']);
        }

        return $next($request);
    }
}
