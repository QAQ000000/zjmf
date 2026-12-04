<?php

if (!function_exists('cmf_get_domain')) {
    function cmf_get_domain(): string
    {
        return app()->bound('request') ? request()->getSchemeAndHttpHost() : (string) config('app.url');
    }
}

if (!function_exists('cmf_get_root')) {
    function cmf_get_root(): string
    {
        return '';
    }
}

if (!function_exists('cmf_is_mobile')) {
    function cmf_is_mobile(): bool
    {
        $ua = app()->bound('request') ? (string) request()->userAgent() : '';
        return (bool) preg_match('/Mobile|Android|iPhone|iPad/i', $ua);
    }
}

if (!function_exists('cmf_is_wechat')) {
    function cmf_is_wechat(): bool
    {
        $ua = app()->bound('request') ? (string) request()->userAgent() : '';
        return str_contains($ua, 'MicroMessenger');
    }
}

if (!function_exists('cmf_get_image_url')) {
    function cmf_get_image_url(?string $file, string $style = ''): string
    {
        if (empty($file)) {
            return '';
        }
        if (str_starts_with($file, 'http://') || str_starts_with($file, 'https://') || str_starts_with($file, '//')) {
            return $file;
        }
        return '/upload/' . ltrim($file, '/');
    }
}

if (!function_exists('cmf_get_asset_url')) {
    function cmf_get_asset_url(?string $file, string $style = ''): string
    {
        return cmf_get_image_url($file, $style);
    }
}

if (!function_exists('cmf_asset_relative_url')) {
    function cmf_asset_relative_url(string $assetUrl): string
    {
        return ltrim(str_replace('/upload/', '', $assetUrl), '/');
    }
}

if (!function_exists('lang')) {
    function lang(string $name, array $vars = [], string $lang = ''): string
    {
        static $dict = null;
        if ($dict === null) {
            $dict = [];
            $files = array_merge(
                [
                    resource_path('lang/zh-cn.php'),
                    base_path('app/Compat/Legacy/common/lang/zh-cn.php'),
                    base_path('app/Compat/Legacy/admin/lang/zh-cn.php'),
                ],
                glob(base_path('app/Compat/Legacy/admin/lang/zh-cn/*.php')) ?: []
            );
            foreach ($files as $file) {
                if (file_exists($file)) {
                    $loaded = include $file;
                    if (is_array($loaded)) {
                        $dict = array_merge($dict, $loaded);
                    }
                }
            }
            $pubLang = base_path('public/language/chinese.php');
            if (file_exists($pubLang)) {
                $_LANG = [];
                include $pubLang;
                if (is_array($_LANG)) {
                    $dict = array_merge($_LANG, $dict);
                }
            }
        }
        $val = $dict[$name] ?? $name;
        if (!empty($vars) && is_string($val)) {
            foreach ($vars as $k => $v) {
                $val = str_replace(['{:' . $k . '}', ':' . $k], (string) $v, $val);
            }
        }
        return (string) $val;
    }
}

if (!function_exists('cmf_get_current_admin_theme')) {
    function cmf_get_current_admin_theme(): string
    {
        return function_exists('adminTheme') ? (string) adminTheme() : 'default';
    }
}

if (!function_exists('cmf_get_current_theme')) {
    function cmf_get_current_theme(): string
    {
        return function_exists('configuration') ? (string) (configuration('home_default_theme') ?: 'default') : 'default';
    }
}

if (!function_exists('cmf_version')) {
    function cmf_version(): string
    {
        return (string) config('zjmf.version', '3.5.8');
    }
}

if (!function_exists('cmf_plugin_url')) {
    function cmf_plugin_url(string $url, array $vars = [], bool $domain = false): string
    {
        $query = !empty($vars) ? '?' . http_build_query($vars) : '';
        $path = '/plugin/' . ltrim($url, '/') . $query;
        return $domain ? cmf_get_domain() . $path : $path;
    }
}
