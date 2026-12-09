<?php

namespace App\Services\Security;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Browser-bound, purpose-separated, one-use challenges in the existing cache. */
final class LoginChallenges
{
    public function issue(string $purpose, array $data, int $ttl = 300): string
    {
        $token = bin2hex(random_bytes(32));
        Cache::put($this->key($purpose, $token), $data + ['browser' => $this->browser(), 'failures' => 0], $ttl);

        return $token;
    }

    public function read(string $purpose, string $token): array
    {
        $data = Cache::get($this->key($purpose, $token));
        if (! is_array($data) || ! hash_equals($data['browser'], $this->browser())) {
            $this->invalid();
        }

        return $data;
    }

    public function consume(string $purpose, string $token, Closure $callback): mixed
    {
        $key = $this->key($purpose, $token);

        return Cache::lock($key.':lock', 30)->block(5, function () use ($purpose, $token, $callback, $key) {
            $data = $this->read($purpose, $token);
            Cache::forget($key);

            return $callback($data);
        });
    }

    public function code(string $purpose, string $token, mixed $code, Closure $callback): mixed
    {
        $key = $this->key($purpose, $token);

        return Cache::lock($key.':lock', 30)->block(5, function () use ($purpose, $token, $code, $callback, $key) {
            $data = $this->read($purpose, $token);
            if (! is_string($code) || ! preg_match('/\A[0-9]{6}\z/', $code)
                || ! hash_equals($data['code_hash'], hash('sha256', $code))) {
                if (++$data['failures'] >= 5 || $data['expires'] <= time()) {
                    Cache::forget($key);
                } else {
                    Cache::put($key, $data, max(1, $data['expires'] - time()));
                }
                $this->invalid();
            }
            Cache::forget($key);

            return $callback($data);
        });
    }

    public function key(string $purpose, string $token): string
    {
        $namespace = DB::connection()->getDatabaseName().':'.DB::connection()->getTablePrefix();

        return 'login-challenge:'.hash('sha256', $namespace.':'.$purpose.':'.$token);
    }

    public function browser(): string
    {
        $session = request()->session();
        if (! $session->has('alternative_login_browser')) {
            $session->put('alternative_login_browser', bin2hex(random_bytes(32)));
        }

        return $session->get('alternative_login_browser');
    }

    public function invalid(): never
    {
        throw ValidationException::withMessages(['authentication' => '验证失败或已过期，请重试']);
    }
}
