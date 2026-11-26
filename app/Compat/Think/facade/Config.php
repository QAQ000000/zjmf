<?php

namespace think\facade;

class Config
{
    public static function get(?string $name = null, mixed $default = null): mixed
    {
        if ($name === null || $name === '') {
            return config()->all();
        }
        $key = rtrim($name, '.');
        return config($key, $default);
    }

    public static function set(string|array $name, mixed $value = null): void
    {
        if (is_array($name)) {
            config($name);
        } else {
            config([$name => $value]);
        }
    }

    public static function has(string $name): bool
    {
        return config()->has(rtrim($name, '.'));
    }

    public static function pull(string $name = ''): mixed
    {
        return static::get($name, []);
    }
}
