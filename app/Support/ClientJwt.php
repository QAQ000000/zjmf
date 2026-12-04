<?php

namespace App\Support;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use stdClass;

final class ClientJwt
{
    private const ALGORITHM = 'HS256';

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
        return str_pad((string) (config('zjmf.jwt_key') ?: config('jwtkey')), 32, '0');
    }
}
