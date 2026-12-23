<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

final class HostSyncSignature
{
    private const FRESHNESS_SECONDS = 300;
    private const NONCE_SECONDS = 86400;
    private const STATE_FIELDS = [
        'type', 'host_id', 'domain', 'domainstatus', 'username', 'password', 'os', 'os_url',
        'dedicatedip', 'assignedips', 'port', 'nextduedate', 'suspendreason', 'ippassword',
    ];

    public static function sign(array $params, string $token): array
    {
        // Keep the older signature on outgoing notifications for downstream versions that use it.
        $params = array_replace($params, createSign(['id' => (string) $params['id']], $token), [
            'signed_at' => now()->timestamp,
            'sync_nonce' => bin2hex(random_bytes(16)),
        ]);
        $params['payload_signature'] = self::digest($params, $token)
            ?? throw new InvalidArgumentException('Invalid host synchronization payload.');

        return $params;
    }

    public static function hasEnvelope(array $params): bool
    {
        return array_key_exists('signature_version', $params) || self::hasLocalEnvelope($params);
    }

    private static function hasLocalEnvelope(array $params): bool
    {
        return array_intersect_key($params, array_flip(['signed_at', 'sync_nonce', 'payload_signature'])) !== [];
    }

    public static function hasState(array $params): bool
    {
        return array_intersect_key($params, array_flip(self::STATE_FIELDS)) !== [];
    }

    /** @return array<string, string>|null */
    public static function verify(array $params, string $token): ?array
    {
        if (array_key_exists('signature_version', $params)) {
            return self::verifyFinance($params, $token);
        }
        $now = now()->timestamp;
        $timestamp = self::timestamp($params);
        if ($timestamp === null || $timestamp < $now - self::FRESHNESS_SECONDS || $timestamp > $now + self::FRESHNESS_SECONDS
            || !self::matches($params, $token)) {
            return null;
        }

        return self::payload($params);
    }

    /** Finance 3.8 signs the full, sorted form before the host field allowlist is applied. */
    private static function verifyFinance(array $params, string $token): ?array
    {
        $signature = $params['signature'] ?? null;
        $nonce = $params['nonce'] ?? null;
        $timestamp = self::timestamp($params, 'timestamp');
        if (!in_array($params['signature_version'], ['2', 2], true) || self::hasLocalEnvelope($params)
            || $token === '' || !is_string($signature) || !is_string($nonce) || !preg_match('/\A[a-f0-9]{32}\z/', $nonce)
            || !is_string($params['rand_str'] ?? null) || $params['rand_str'] === ''
            || $timestamp === null || abs(now()->timestamp - $timestamp) > self::FRESHNESS_SECONDS
            || !isset($params['id'], $params['host_id'])) {
            return null;
        }

        unset($params['signature'], $params['token']);
        foreach ($params as $key => $value) {
            if (!is_int($value) && !is_string($value)) {
                return null;
            }
            $params[$key] = (string) $value;
        }
        ksort($params, SORT_STRING);
        $json = json_encode($params, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($json) || !hash_equals(hash_hmac('sha256', $json, $token), strtolower($signature))) {
            return null;
        }

        return self::payload($params);
    }

    public static function nonceKey(int $hostId, string $token, string $nonce): string
    {
        return 'zjmf:host-sync:' . $hostId . ':' . hash_hmac('sha256', $nonce, $token);
    }

    public static function claim(string $key): bool
    {
        return Cache::add($key, 'processing', self::NONCE_SECONDS);
    }

    public static function finish(string $key): void
    {
        Cache::put($key, 'accepted', self::NONCE_SECONDS);
    }

    public static function refreshForRetry(array $params, string $token): ?array
    {
        $now = now()->timestamp;
        $timestamp = self::timestamp($params);
        if ($timestamp === null || $timestamp > $now + self::FRESHNESS_SECONDS
            || $timestamp + self::NONCE_SECONDS - 2 * self::FRESHNESS_SECONDS <= $now || !self::matches($params, $token)) {
            return null;
        }

        // The queued original stays fixed. A retry renews its transport timestamp, not its event nonce.
        $params['signed_at'] = $now;
        $params['payload_signature'] = self::digest($params, $token);

        return $params;
    }

    private static function timestamp(array $params, string $field = 'signed_at'): ?int
    {
        $value = $params[$field] ?? null;
        if (!is_int($value) && !is_string($value)) {
            return null;
        }
        $timestamp = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $timestamp === false ? null : $timestamp;
    }

    private static function matches(array $params, string $token): bool
    {
        $signature = $params['payload_signature'] ?? null;
        $expected = self::digest($params, $token);

        return $token !== '' && is_string($signature) && $expected !== null && hash_equals($expected, $signature);
    }

    private static function digest(array $params, string $token): ?string
    {
        $nonce = $params['sync_nonce'] ?? null;
        $payload = self::payload($params);
        $timestamp = self::timestamp($params);
        if ($payload === null || !isset($payload['id']) || $timestamp === null
            || !is_string($nonce) || preg_match('/\A[0-9a-f]{32}\z/', $nonce) !== 1) {
            return null;
        }

        // Form submissions stringify scalar values, so signatures are identical for both form and JSON transport.
        $payload['signed_at'] = (string) $timestamp;
        $payload['sync_nonce'] = $nonce;
        ksort($payload, SORT_STRING);
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return is_string($json) ? hash_hmac('sha256', 'zjmf-host-sync-v2:' . $json, $token) : null;
    }

    private static function payload(array $params): ?array
    {
        $payload = [];
        foreach (['id', ...self::STATE_FIELDS] as $field) {
            if (!array_key_exists($field, $params)) {
                continue;
            }
            $value = $params[$field];
            if (!is_string($value) && !is_int($value)) {
                return null;
            }
            $payload[$field] = (string) $value;
        }

        return $payload;
    }
}
