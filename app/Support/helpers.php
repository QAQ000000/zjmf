<?php

use App\Services\PluginManager;
use Illuminate\Support\Facades\Cache;

if (!function_exists('cmf_remove_xss')) {
    function cmf_remove_xss(?string $val): string
    {
        return htmlspecialchars((string) $val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('cmf_password')) {
    function cmf_password(string $pw, string $authCode = ''): string
    {
        if ($authCode === '') {
            $authCode = (string) (config('database.authcode') ?: (function_exists('configuration') ? configuration('web_authcode') : ''));
        }
        return '###' . md5(md5($authCode . $pw));
    }
}

if (!function_exists('cmf_compare_password')) {
    function cmf_compare_password(string $password, string $passwordInDb): bool
    {
        if (str_starts_with($passwordInDb, '###')) {
            return hash_equals($passwordInDb, cmf_password($password));
        }
        return password_verify($password, $passwordInDb);
    }
}

if (!function_exists('hook')) {
    function hook(string $hook, mixed $params = null): array
    {
        return app(PluginManager::class)->hook($hook, $params);
    }
}

if (!function_exists('input')) {
    function input(string $key = '', mixed $default = null, string|array|null $filter = null): mixed
    {
        $req = request();
        if ($key === '') {
            return $req->all();
        }
        if (str_contains($key, '.')) {
            [$scope, $name] = explode('.', $key, 2);
            $scopeLower = strtolower($scope);
            if ($scopeLower === 'post') {
                return $name === '' ? $req->post() : $req->post($name, $default);
            }
            if ($scopeLower === 'get') {
                return $name === '' ? $req->query() : $req->query($name, $default);
            }
            if ($scopeLower === 'param' || $scopeLower === 'put' || $scopeLower === 'delete' || $scopeLower === 'request') {
                return $name === '' ? $req->all() : $req->input($name, $req->route($name, $default));
            }
            if ($scopeLower === 'header') {
                return $name === '' ? $req->header() : $req->header($name, $default);
            }
            if ($scopeLower === 'server') {
                return $name === '' ? $req->server() : $req->server($name, $default);
            }
            if ($scopeLower === 'cookie') {
                return $name === '' ? $req->cookie() : $req->cookie($name, $default);
            }
            if ($scopeLower === 'session') {
                return $name === '' ? session()->all() : session($name, $default);
            }
        }
        return $req->input($key, $req->route($key, $default));
    }
}

if (!function_exists('json')) {
    function json(mixed $data = [], int $code = 200, array $header = []): mixed
    {
        if (defined('VIEW_TEMPLATE_RETURN_ARRAY') && VIEW_TEMPLATE_RETURN_ARRAY === true) {
            return $data;
        }
        return response()->json($data, $code, $header);
    }
}

if (!function_exists('tp_cache')) {
    function tp_cache(string $name, mixed $value = '', ?int $expire = null): mixed
    {
        if ($value === '') {
            return Cache::get($name);
        }
        if (is_null($value)) {
            return Cache::forget($name);
        }
        return Cache::put($name, $value, $expire ?? 3600);
    }
}

require_once __DIR__ . '/cmf_helpers.php';
require_once __DIR__ . '/legacy_common.php';
require_once __DIR__ . '/legacy_admin_common.php';

if (file_exists(__DIR__ . '/legacy_home_common.php')) {
    require_once __DIR__ . '/legacy_home_common.php';
}
