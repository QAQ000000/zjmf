<?php

namespace App\Services\Security;

use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

/** Keeps the legacy scalar code keys while bounding each reset challenge. */
final class PasswordResetChallenges
{
    private const LEGACY_METADATA_TTL = 1800;

    public function __construct(private readonly AuthenticationPolicy $policy) {}

    public function issue(string $key, #[\SensitiveParameter] int|string $code, int $clientId): bool
    {
        try {
            Cache::lock($this->lockKey($key), 30)->block(5, function () use ($key, $code, $clientId): void {
                $ttl = $this->policy->value('password_reset_code_ttl');
                Cache::put($key, $code, $ttl);
                Cache::put($this->metadataKey($key), $this->metadata($code, $clientId, $ttl), $ttl);
            });
            return true;
        } catch (LockTimeoutException) {
            return false;
        }
    }

    public function consume(string $key, #[\SensitiveParameter] mixed $provided, int $clientId, Closure $reset): array
    {
        try {
            return Cache::lock($this->lockKey($key), 30)->block(5, function () use ($key, $provided, $clientId, $reset): array {
                $code = Cache::get($key);
                if (!is_scalar($code) || (string) $code === '') {
                    return ['state' => 'expired'];
                }
                $metadata = Cache::get($this->metadataKey($key));
                if (!is_array($metadata) || !hash_equals($metadata['fingerprint'], hash('sha256', (string) $code))) {
                    // An existing scalar code keeps its original cache expiry; never re-save it.
                    $metadata = $this->metadata($code, $clientId, self::LEGACY_METADATA_TTL);
                }
                if ($metadata['client_id'] !== $clientId) {
                    return ['state' => 'invalid'];
                }
                $ttl = $metadata['expires_at'] - time();
                if ($ttl <= 0 || !empty($metadata['used'])
                    || $metadata['failures'] >= $this->policy->value('password_reset_max_attempts')) {
                    $this->forget($key);
                    return ['state' => 'expired'];
                }
                if (!is_scalar($provided) || !hash_equals((string) $code, trim((string) $provided))) {
                    $metadata['failures']++;
                    if ($metadata['failures'] >= $this->policy->value('password_reset_max_attempts')) {
                        $this->forget($key);
                    } else {
                        Cache::put($this->metadataKey($key), $metadata, $ttl);
                    }
                    return ['state' => 'invalid'];
                }
                // If persistence succeeds but logging fails, this challenge must stay consumed.
                $metadata['used'] = true;
                Cache::put($this->metadataKey($key), $metadata, $ttl);
                $result = $reset();
                $data = $result instanceof JsonResponse ? $result->getData(true) : $result;
                if (($data['status'] ?? null) === 200) {
                    $this->forget($key);
                } else {
                    $metadata['used'] = false;
                    Cache::put($this->metadataKey($key), $metadata, $ttl);
                }
                return ['state' => 'matched', 'result' => $result];
            });
        } catch (LockTimeoutException) {
            return ['state' => 'busy'];
        }
    }

    private function metadata(int|string $code, int $clientId, int $ttl): array
    {
        return ['fingerprint' => hash('sha256', (string) $code), 'client_id' => $clientId,
            'failures' => 0, 'expires_at' => time() + $ttl];
    }

    private function forget(string $key): void
    {
        Cache::forget($key);
        Cache::forget($this->metadataKey($key));
    }

    private function metadataKey(string $key): string
    {
        return 'password-reset:challenge:'.hash('sha256', $key);
    }

    private function lockKey(string $key): string
    {
        return $this->metadataKey($key).':lock';
    }
}
