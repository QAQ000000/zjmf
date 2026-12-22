<?php

namespace App\Support\Credentials;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use SensitiveParameter;

final class CredentialCipher
{
    private const PREFIX = 'zcred:1:';

    public static function isEncrypted(string $value): bool
    {
        return str_starts_with($value, 'zcred:');
    }

    public static function manualPassword(#[SensitiveParameter] string $value): string
    {
        return self::isEncrypted($value) ? self::decrypt($value, 'manual') : $value;
    }

    public static function encrypt(#[SensitiveParameter] string $plain, string $purpose): string
    {
        $value = $plain === '' ? '' : self::PREFIX.self::cipher($purpose)->encryptString($plain);
        if (in_array($purpose, ['host', 'manual', 'server'], true) && strlen($value) > 2048) {
            throw new \LengthException('Encrypted credential exceeds storage capacity.');
        }

        return $value;
    }

    public static function decrypt(#[SensitiveParameter] string $ciphertext, string $purpose): string
    {
        if ($ciphertext === '') {
            return '';
        }
        if (! str_starts_with($ciphertext, self::PREFIX)) {
            throw new DecryptException('Unknown credential format.');
        }

        $payload = substr($ciphertext, strlen(self::PREFIX));
        $bytes = base64_decode($payload, true);
        if ($bytes === false || base64_encode($bytes) !== $payload) {
            throw new DecryptException('Invalid credential encoding.');
        }

        return self::cipher($purpose)->decryptString($payload);
    }

    private static function cipher(string $purpose): Encrypter
    {
        $key = hash_hkdf('sha256', CredentialKey::read(), 32, 'zcred:1:'.$purpose);

        return new Encrypter($key, 'aes-256-gcm');
    }
}
