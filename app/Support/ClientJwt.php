<?php

namespace App\Support;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use LogicException;
use stdClass;

final class ClientJwt
{
    private const ALGORITHM = 'HS256';
    private const LEGACY_PUBLIC_KEY = 'op8FhjzGHRUaPsOXLdu24CmD90EJ3l';
    private const DOCUMENTATION_PLACEHOLDER = 'replace-with-a-deployment-specific-secret';

    public static function encode(array $payload): string
    {
        return JWT::encode($payload, self::signingKey(), self::ALGORITHM);
    }

    public static function decode(string $token): stdClass
    {
        return JWT::decode($token, new Key(self::signingKey(), self::ALGORITHM));
    }

    private static function signingKey(): string
    {
        $key = config('zjmf.jwt_key');
        $allowsLegacyKey = app()->environment('local', 'testing');

        if ($allowsLegacyKey && ($key === null || $key === '')) {
            $key = config('jwtkey');
        }

        if (!is_string($key) || trim($key) === '') {
            throw new LogicException('A deployment-specific ZJMF_JWT_KEY is required.');
        }

        $key = str_pad($key, 32, '0');
        if (trim($key, '0') === '' || (!$allowsLegacyKey && in_array($key, [
            str_pad(self::LEGACY_PUBLIC_KEY, 32, '0'),
            self::DOCUMENTATION_PLACEHOLDER,
        ], true))) {
            throw new LogicException('A deployment-specific ZJMF_JWT_KEY is required.');
        }

        return $key;
    }
}
