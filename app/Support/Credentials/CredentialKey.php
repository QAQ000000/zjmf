<?php

namespace App\Support\Credentials;

use Illuminate\Encryption\Encrypter;
use RuntimeException;

final class CredentialKey
{
    public static function read(): string
    {
        $value = (string) config('zjmf.credential_key');
        if ($value === '' && is_readable(self::path())) {
            $value = trim((string) file_get_contents(self::path()));
        }
        $key = str_starts_with($value, 'base64:') ? base64_decode(substr($value, 7), true) : false;
        $appKey = (string) config('app.key');
        if (str_starts_with($appKey, 'base64:')) {
            $appKey = base64_decode(substr($appKey, 7), true);
        }
        if ($key === false || strlen($key) !== 32 || $key === $appKey || $key === config('zjmf.aes.key')) {
            throw new RuntimeException('Missing or invalid independent ZJMF credential key. Check site configuration and key backup.');
        }

        return $key;
    }

    /** Called only during first schema upgrade. Never replace a missing key on a request or retry. */
    public static function initialize(): void
    {
        $path = self::path();
        if ((string) config('zjmf.credential_key') === '' && ! file_exists($path)) {
            $mask = umask(0077);
            try {
                $file = fopen($path, 'xb');
                if (! $file) {
                    throw new RuntimeException('Unable to create the site credential key.');
                }
                try {
                    $value = 'base64:'.base64_encode(Encrypter::generateKey('aes-256-gcm'));
                    if (fwrite($file, $value) !== strlen($value) || ! fflush($file)) {
                        throw new RuntimeException('Unable to persist the site credential key.');
                    }
                } finally {
                    fclose($file);
                }
            } finally {
                umask($mask);
            }
        }
        self::read();
    }

    private static function path(): string
    {
        return storage_path('zjmf-credentials.key');
    }
}
