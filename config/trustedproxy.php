<?php

return [
    'proxies' => array_values(array_filter(
        array_map('trim', explode(',', (string) env('ZJMF_TRUSTED_PROXIES', ''))),
        static function (string $address): bool {
            [$ip, $prefix] = array_pad(explode('/', $address, 2), 2, null);
            if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                return false;
            }

            return $prefix === null || (ctype_digit($prefix) && (int) $prefix <= (str_contains($ip, ':') ? 128 : 32));
        },
    )),
];
