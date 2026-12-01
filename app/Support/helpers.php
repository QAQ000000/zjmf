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
        $legacy = new \think\Request($req);
        $has = str_starts_with($key, '?');
        if ($has) {
            $key = substr($key, 1);
        }
        $scope = 'param';
        $name = $key;
        if (str_contains($key, '.')) {
            [$candidate, $field] = explode('.', $key, 2);
            if (in_array(strtolower($candidate), ['post', 'get', 'param', 'put', 'patch', 'delete', 'request', 'header', 'server', 'cookie', 'session'], true)) {
                $scope = strtolower($candidate);
                $name = $field;
            }
        }
        if ($has) {
            return $legacy->has($name, $scope, (bool) $default);
        }
        if ($key === '') {
            return $req->all();
        }
        return match ($scope) {
            'post' => $legacy->post($name, $default, $filter),
            'get' => $legacy->get($name, $default, $filter),
            'header' => $name === '' ? $req->header() : $req->header($name, $default),
            'server' => $name === '' ? $req->server() : $req->server($name, $default),
            'cookie' => $name === '' ? $req->cookie() : $req->cookie($name, $default),
            'session' => $name === '' ? session()->all() : session($name, $default),
            default => $legacy->param($name, $default, $filter),
        };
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

if (!function_exists('db_alias')) {
    /**
     * Qualify a raw SQL column reference with the real table prefix.
     *
     * Laravel only prefixes table names it builds itself; a hand-written
     * `orderByRaw('t.status')` or `selectRaw('a.id')` keeps the bare alias and
     * fails with "Unknown column" once the connection uses a prefix (shd_).
     * Build those fragments through this helper instead of hard-coding aliases:
     * `db_alias('t.status')` returns `shd_t.status`.
     */
    function db_alias(string $column, ?string $connection = null): string
    {
        $column = trim($column);
        $prefix = (string) \Illuminate\Support\Facades\DB::connection($connection)->getTablePrefix();
        if ($prefix === '') {
            return $column;
        }
        $alias = strtok($column, '.');
        if ($alias !== false && str_starts_with($alias, $prefix)) {
            return $column;
        }

        return $prefix.$column;
    }
}
