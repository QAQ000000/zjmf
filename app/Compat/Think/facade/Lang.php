<?php

namespace think\facade;

class Lang
{
    public static function get(?string $name = null, array $vars = [], string $lang = ''): mixed
    {
        if ($name === null) {
            return '';
        }
        return function_exists('lang') ? lang($name, $vars, $lang) : __($name, $vars, $lang ?: null);
    }

    public static function range(string $lang = ''): string
    {
        if ($lang !== '') {
            app()->setLocale($lang);
        }
        return app()->getLocale();
    }

    public static function load(string|array $file, string $range = ''): array
    {
        $loaded = [];
        foreach ((array) $file as $f) {
            if (is_string($f) && is_file($f)) {
                $data = include $f;
                if (is_array($data)) {
                    $loaded = array_merge($loaded, $data);
                }
            }
        }
        return $loaded;
    }
}
