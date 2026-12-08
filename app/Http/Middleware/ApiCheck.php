<?php

namespace App\Http\Middleware;

use App\Support\ThinkDbBridge;
use App\Support\PasswordHashes;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class ApiCheck
{
    private const IP_LIMIT = 60;
    private const ACCOUNT_LIMIT = 20;
    private const LIMIT_SECONDS = 60;

    public function handle(Request $request, Closure $next): Response
    {
        $clientIp = (string) $request->ip();
        $ipKey = 'legacy-api-auth:ip:' . hash('sha256', $clientIp);
        if (RateLimiter::tooManyAttempts($ipKey, self::IP_LIMIT)) {
            return $this->throttled($ipKey);
        }

        $token = (string) $request->header('authorization', '');
        if ($token === '') {
            return $this->failure('请输入用户名密码', $ipKey);
        }

        $parts = explode(' ', $token);
        $raw = count($parts) > 1 ? ($parts[1] ?? '') : ($parts[0] ?? '');
        $decoded = base64_decode($raw, true);
        if ($decoded === false || !str_contains($decoded, ':')) {
            return $this->failure('参数错误', $ipKey);
        }

        $pos = strpos($decoded, ':');
        $username = substr($decoded, 0, $pos);
        $password = substr($decoded, $pos + 1);
        $accountKey = 'legacy-api-auth:account:' . hash('sha256', $clientIp . "\0" . mb_strtolower(trim($username)));
        if (RateLimiter::tooManyAttempts($accountKey, self::ACCOUNT_LIMIT)) {
            return $this->throttled($accountKey);
        }

        $api = ThinkDbBridge::name('api')
            ->where('username', $username)
            ->find();

        if (empty($api) || !PasswordHashes::verify($password, $api['password'], api: true)) {
            return $this->failure('账号或密码错误', $ipKey, $accountKey);
        }

        $allowedIps = array_filter(array_map('trim', explode(',', (string) ($api['ip'] ?? ''))));
        if (!empty($allowedIps) && !in_array($clientIp, $allowedIps, true)) {
            return $this->failure('当前IP不允许访问', $ipKey, $accountKey);
        }

        PasswordHashes::upgrade('api', (int) $api['id'], $password, $api['password'], api: true);

        return $next($request);
    }

    private function failure(string $message, string ...$keys): Response
    {
        foreach ($keys as $key) {
            RateLimiter::hit($key, self::LIMIT_SECONDS);
        }

        return response()->json(['status' => 400, 'msg' => $message]);
    }

    private function throttled(string $key): Response
    {
        return response()->json(['status' => 429, 'msg' => '尝试次数过多，请稍后再试'], 429, [
            'Retry-After' => RateLimiter::availableIn($key),
        ]);
    }
}
