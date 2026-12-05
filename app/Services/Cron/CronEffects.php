<?php

namespace App\Services\Cron;

/** Retain the legacy command namespace for task helpers, including static transaction closures. */
final class CronEffects
{
    private static function call(string $name, array $arguments)
    {
        $namespaced = 'app\\admin\\command\\'.$name;
        return function_exists($namespaced) ? $namespaced(...$arguments) : $name(...$arguments);
    }

    public static function active_log_final(...$arguments)
    {
        return self::call('active_log_final', $arguments);
    }

    public static function aesPasswordDecode(...$arguments)
    {
        return self::call('aesPasswordDecode', $arguments);
    }

    public static function app(...$arguments)
    {
        return self::call('app', $arguments);
    }

    public static function asyncCurlMulti(...$arguments)
    {
        return self::call('asyncCurlMulti', $arguments);
    }

    public static function batch_curl(...$arguments)
    {
        return self::call('batch_curl', $arguments);
    }

    public static function batch_curl_post(...$arguments)
    {
        return self::call('batch_curl_post', $arguments);
    }

    public static function cancelRequest(...$arguments)
    {
        return self::call('cancelRequest', $arguments);
    }

    public static function checkCertify(...$arguments)
    {
        return self::call('checkCertify', $arguments);
    }

    public static function checkHostIsCancel(...$arguments)
    {
        return self::call('checkHostIsCancel', $arguments);
    }

    public static function check_type_is_use(...$arguments)
    {
        return self::call('check_type_is_use', $arguments);
    }

    public static function cmf_encrypt(...$arguments)
    {
        return self::call('cmf_encrypt', $arguments);
    }

    public static function config(...$arguments)
    {
        return self::call('config', $arguments);
    }

    public static function configuration(...$arguments)
    {
        return self::call('configuration', $arguments);
    }

    public static function date(...$arguments)
    {
        return self::call('date', $arguments);
    }

    public static function getConfig(...$arguments)
    {
        return self::call('getConfig', $arguments);
    }

    public static function getNewOrderArr(...$arguments)
    {
        return self::call('getNewOrderArr', $arguments);
    }

    public static function getZjmfUpstreamProductConfig(...$arguments)
    {
        return self::call('getZjmfUpstreamProductConfig', $arguments);
    }

    public static function hook(...$arguments)
    {
        return self::call('hook', $arguments);
    }

    public static function lang(...$arguments)
    {
        return self::call('lang', $arguments);
    }

    public static function now(...$arguments)
    {
        return self::call('now', $arguments);
    }

    public static function plugin_root(...$arguments)
    {
        return self::call('plugin_root', $arguments);
    }

    public static function pushHostInfo(...$arguments)
    {
        return self::call('pushHostInfo', $arguments);
    }

    public static function report(...$arguments)
    {
        return self::call('report', $arguments);
    }

    public static function request(...$arguments)
    {
        return self::call('request', $arguments);
    }

    public static function storage_path(...$arguments)
    {
        return self::call('storage_path', $arguments);
    }

    public static function strtotime(...$arguments)
    {
        return self::call('strtotime', $arguments);
    }

    public static function time(...$arguments)
    {
        return self::call('time', $arguments);
    }

    public static function updateConfiguration(...$arguments)
    {
        return self::call('updateConfiguration', $arguments);
    }

    public static function zjmfApiLogin(...$arguments)
    {
        return self::call('zjmfApiLogin', $arguments);
    }
}
