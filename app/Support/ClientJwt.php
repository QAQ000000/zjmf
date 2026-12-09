<?php

namespace App\Support;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Encryption\Encrypter;
use RuntimeException;
use stdClass;

final class ClientJwt
{
    private const ALGORITHM = 'HS256';
    private const RETIRED_KEY = 'op8FhjzGHRUaPsOXLdu24CmD90EJ3l';

    public static function encode(array $payload): string
    {
        return JWT::encode($payload, self::signingKey(), self::ALGORITHM);
    }

    public static function decode(string $token): stdClass
    {
        return JWT::decode($token, new Key(self::signingKey(), self::ALGORITHM));
    }

    public static function oauthPasswordFingerprint(string $storedPassword): string
    {
        return hash_hmac('sha256', "oauth-password\0".$storedPassword, self::signingKey());
    }

    private static function signingKey(): string
    {
        $key = config('zjmf.jwt_key');
        $appKey = config('app.key');
        // Old cached configurations can retain the published key; retire it at use time.
        if ($key === null || (is_string($key) && (trim($key) === '' || self::isRetired($key)))) {
            $key = $appKey;
        }
        if (!is_string($key) || trim($key) === '' || self::isRetired($key)) {
            throw new RuntimeException('JWT signing requires a valid site-specific key.');
        }
        if ($key === $appKey) {
            $decoded = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;
            if (!is_string($decoded) || !Encrypter::supported($decoded, config('app.cipher', 'AES-256-CBC'))) {
                throw new RuntimeException('JWT signing requires a valid site-specific key.');
            }
        }

        // Preserve existing custom-key padding and APP_KEY text bytes, including its base64: prefix.
        return str_pad($key, 32, '0');
    }

    private static function isRetired(string $key): bool
    {
        return $key === self::RETIRED_KEY || $key === str_pad(self::RETIRED_KEY, 32, '0');
    }
}
