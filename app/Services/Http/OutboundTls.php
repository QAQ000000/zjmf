<?php

namespace App\Services\Http;

use CurlHandle;

final class OutboundTls
{
    public static function configure(CurlHandle $handle, bool $required = false): void
    {
        $verify = $required || config('zjmf.outbound_tls_verify', true) !== false;
        curl_setopt_array($handle, [
            CURLOPT_SSL_VERIFYPEER => $verify,
            CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
        ]);
    }
}
