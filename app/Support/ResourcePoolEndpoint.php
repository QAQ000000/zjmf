<?php

namespace App\Support;

final class ResourcePoolEndpoint
{
    public static function configured(): ?string
    {
        $url = rtrim(trim((string) config('zjmf.resource_pool_url')), '/');
        $parts = parse_url($url);
        if (!is_array($parts) || !filter_var($url, FILTER_VALIDATE_URL) || ($parts['scheme'] ?? null) !== 'https'
            || empty($parts['host']) || array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($parts))) {
            return null;
        }

        return $url;
    }

    public static function protects(string $url): bool
    {
        $endpoint = self::configured();

        return $endpoint !== null && ($url === $endpoint || str_starts_with($url, $endpoint.'/'));
    }
}
