<?php

namespace App\Services\AgentIntegration;

use Symfony\Component\HttpFoundation\IpUtils;

final class IpAllowlist
{
    public static function normalize(string $entry): ?string
    {
        [$address, $prefix] = array_pad(explode('/', trim($entry), 2), 2, null);
        $address = filter_var($address, FILTER_VALIDATE_IP);
        if ($address === false) {
            return null;
        }
        $packed = inet_pton($address);
        $canonical = inet_ntop($packed);
        $maxPrefix = strlen($packed) * 8;
        if ($prefix === null) {
            return $canonical;
        }
        if (!ctype_digit($prefix) || (int) $prefix < 1 || (int) $prefix > $maxPrefix) {
            return null;
        }

        return (int) $prefix === $maxPrefix ? $canonical : $canonical.'/'.(int) $prefix;
    }

    public static function matches(string $ip, array $entries): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP) !== false && IpUtils::checkIp($ip, $entries);
    }
}
