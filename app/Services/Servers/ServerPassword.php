<?php

namespace App\Services\Servers;

use App\Support\Credentials\CredentialCipher;
use LengthException;
use SensitiveParameter;

final class ServerPassword
{
    public const INVALID = '服务器密码格式不正确或加密后超出存储长度';

    public static function encrypt(#[SensitiveParameter] mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        try {
            return CredentialCipher::encrypt((string) $value, 'server');
        } catch (LengthException) {
            return null;
        }
    }

    public static function fromDcimInput(#[SensitiveParameter] mixed $value): ?string
    {
        return is_scalar($value) ? html_entity_decode((string) $value, ENT_QUOTES) : null;
    }

    public static function decode(#[SensitiveParameter] ?string $stored): string|false
    {
        return $stored === '' ? '' : aesPasswordDecode($stored);
    }
}
