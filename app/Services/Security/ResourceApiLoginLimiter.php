<?php

namespace App\Services\Security;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

final class ResourceApiLoginLimiter
{
    public function __construct(private readonly AuthenticationPolicy $policy) {}

    public function retryAfter(string $name, string $ip): int
    {
        $remaining = 0;
        foreach ($this->keys($name, $ip) as $key) {
            $remaining = max($remaining, (int) Cache::get($key.':blocked', 0) - now()->timestamp);
        }
        return $remaining;
    }

    public function recordFailure(string $name, string $ip): int
    {
        $keys = $this->keys($name, $ip);
        try {
            return Cache::lock($keys['ip'].':lock', 10)->block(2, function () use ($name, $ip, $keys): int {
                if (($retry = $this->retryAfter($name, $ip)) > 0) {
                    return $retry;
                }
                $settings = $this->policy->values();
                foreach ($keys as $type => $key) {
                    if (RateLimiter::hit($key, $settings['resource_api_login_window']) >= $settings['resource_api_login_'.$type.'_limit']) {
                        Cache::put($key.':blocked', now()->timestamp + $settings['resource_api_login_cooldown'], $settings['resource_api_login_cooldown']);
                        RateLimiter::clear($key);
                    }
                }
                return $this->retryAfter($name, $ip);
            });
        } catch (LockTimeoutException) {
            return 1;
        }
    }

    public function clearPair(string $name, string $ip): void
    {
        $keys = $this->keys($name, $ip);
        try {
            Cache::lock($keys['ip'].':lock', 10)->block(2, static function () use ($keys): void {
                RateLimiter::clear($keys['pair']);
                Cache::forget($keys['pair'].':blocked');
            });
        } catch (LockTimeoutException) {
            // A contested cleanup must not turn valid credentials into a server error.
        }
    }

    private function keys(string $name, string $ip): array
    {
        $connection = DB::connection();
        $scope = $connection->getDatabaseName().'|'.$connection->getTablePrefix();
        $prefix = 'resource-api-login:'.hash('sha256', $scope).'|'.hash('sha256', $ip);
        return ['ip' => $prefix, 'pair' => $prefix.':'.hash('sha256', mb_strtolower(trim($name), 'UTF-8'))];
    }
}
