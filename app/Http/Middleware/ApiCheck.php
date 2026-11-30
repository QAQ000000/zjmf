<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class ApiCheck
{
    private const MAX_FAILURES = 20;
    private const LIMIT_SECONDS = 60;

    public function handle(Request $request, Closure $next): Response
    {
        $clientIp = function_exists('get_client_ip') ? get_client_ip() : $request->ip();
        $limitKey = 'legacy-api-auth:'.$clientIp;
        if (RateLimiter::tooManyAttempts($limitKey, self::MAX_FAILURES)) {
            return response()->json(['status' => 429, 'msg' => '尝试次数过多，请稍后再试'], 429, [
                'Retry-After' => RateLimiter::availableIn($limitKey),
            ]);
        }

        $token = (string) $request->header('authorization', '');
        if ($token === '') {
            return $this->failure($limitKey, '请输入用户名密码');
        }

        $parts = explode(' ', $token);
        $raw = count($parts) > 1 ? ($parts[1] ?? '') : ($parts[0] ?? '');
        $decoded = base64_decode($raw, true);
        if ($decoded === false || !str_contains($decoded, ':')) {
            return $this->failure($limitKey, '参数错误');
        }

        $pos = strpos($decoded, ':');
        $username = substr($decoded, 0, $pos);
        $password = substr($decoded, $pos + 1);

        $credentials = DB::table('api')->where('username', $username)->get(['password', 'ip']);
        $legacyHash = md5($password);
        $api = $credentials->first(static function (object $candidate) use ($password, $legacyHash): bool {
            $hash = (string) $candidate->password;

            // Auto-provisioned peers still exchange the stored legacy digest with DCIM.
            return str_starts_with($hash, '$argon2id$')
                ? password_verify($password, $hash)
                : hash_equals(strtolower($hash), $legacyHash);
        });

        if ($api === null) {
            return $this->failure($limitKey, '账号或密码错误');
        }

        $allowedIps = array_filter(array_map('trim', explode(',', (string) $api->ip)));
        if (!empty($allowedIps) && !in_array($clientIp, $allowedIps, true)) {
            return $this->failure($limitKey, '当前IP不允许访问');
        }

        return $next($request);
    }

    private function failure(string $limitKey, string $message): Response
    {
        RateLimiter::hit($limitKey, self::LIMIT_SECONDS);

        return response()->json(['status' => 400, 'msg' => $message]);
    }
}
