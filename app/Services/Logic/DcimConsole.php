<?php

namespace App\Services\Logic;

final class DcimConsole
{
    public static function socketBase(string $url): string
    {
        return str_replace(['https://', 'http://'], ['wss://', 'ws://'], $url);
    }

    public static function isSocket(string $url): bool
    {
        return str_starts_with($url, 'wss://') || str_starts_with($url, 'ws://');
    }

    public static function pagePath(bool $admin): string
    {
        return ($admin ? '/'.config('database.admin_application') : '').'/dcim/novnc';
    }

    public static function hostToken(string $hostPassword): string
    {
        return aesPasswordEncode(cmf_decrypt($hostPassword));
    }

    public static function pageUrl(string $socket, string $password, string $hostPassword, bool $admin, array $extra = []): string
    {
        return request()->domain().self::pagePath($admin).'?'.http_build_query([
            'url' => base64_encode($socket), 'password' => $password, 'host_token' => self::hostToken($hostPassword),
        ] + $extra, '', '&', PHP_QUERY_RFC3986);
    }
}
