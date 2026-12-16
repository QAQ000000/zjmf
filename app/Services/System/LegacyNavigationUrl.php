<?php

namespace App\Services\System;

final class LegacyNavigationUrl
{
    public static function internalPath(string $url): ?string
    {
        $parts = parse_url(trim($url));
        if ($parts === false || isset($parts['scheme']) || isset($parts['host'])) {
            return null;
        }
        return trim($parts['path'] ?? '', '/');
    }

    public static function externalDestination(string $url): ?string
    {
        $parts = parse_url(trim($url));
        $scheme = strtolower($parts['scheme'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true) || !isset($parts['host'])
            || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        if ($port !== ($scheme === 'https' ? 443 : 80)) {
            return null;
        }
        $destination = strtolower($parts['host']).rtrim($parts['path'] ?? '', '/');
        if (isset($parts['fragment']) && $parts['fragment'] !== '') {
            $destination .= '#'.rtrim(explode('?', $parts['fragment'], 2)[0], '/');
        }
        return $destination;
    }
}
