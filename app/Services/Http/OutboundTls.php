<?php

namespace App\Services\Http;

use CurlHandle;

final class OutboundTls
{
    public static function configure(CurlHandle $handle, bool $required = false): void
    {
        curl_setopt_array($handle, self::options($required));
    }

    public static function configureAsync(mixed $handle): void
    {
        foreach (self::options(true) + [CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS] as $key => $value) {
            curl_setopt($handle, $key, $value);
        }
    }

    private static function options(bool $required = false): array
    {
        $verify = $required || config('zjmf.outbound_tls_verify', true) !== false;
        return [
            CURLOPT_SSL_VERIFYPEER => $verify,
            CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
        ];
    }
}
