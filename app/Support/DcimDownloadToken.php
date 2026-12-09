<?php

namespace App\Support;

/**
 * Short-lived signature for the /dcim/download link.
 *
 * The link used to carry aesPasswordEncode(time() . '|zjmf'), whose key is the
 * constant md5('shundai') committed in this repository. Anyone able to read the
 * source could mint a valid token, and the payload carried nothing that tied it to
 * a specific user or file.
 *
 * The signature is now an HMAC over the timestamp, the client id and the file name
 * with a server-only key, so a token only opens the one file it was issued for.
 */
final class DcimDownloadToken
{
    private const TTL = 60;

    public static function make(int $uid, string $name, int $time = 0): string
    {
        $time = $time > 0 ? $time : time();

        return $time.'|'.self::signature($uid, $name, $time);
    }

    /**
     * @return bool true when the token matches this client and file and is still fresh
     */
    public static function verify(mixed $token, int $uid, string $name): bool
    {
        if (!is_string($token) || $token === '') {
            return false;
        }
        $parts = explode('|', $token);
        if (count($parts) !== 2 || !ctype_digit($parts[0])) {
            return false;
        }
        $time = (int) $parts[0];
        if (time() - $time >= self::TTL || $time > time() + 5) {
            return false;
        }

        return hash_equals(self::signature($uid, $name, $time), $parts[1]);
    }

    private static function signature(int $uid, string $name, int $time): string
    {
        return hash_hmac('sha256', $uid.'|'.$name.'|'.$time, self::key());
    }

    /**
     * APP_KEY is unique per installation and never leaves the server. It is also the
     * key zjmf.jwt_key falls back to, so a site that already runs has one.
     */
    private static function key(): string
    {
        $key = (string) config('app.key');
        if ($key === '') {
            $key = (string) config('zjmf.jwt_key');
        }
        if (str_starts_with($key, 'base64:')) {
            $key = (string) base64_decode(substr($key, 7), true);
        }

        return $key !== '' ? $key : 'zjmf-local-download-signing';
    }
}
