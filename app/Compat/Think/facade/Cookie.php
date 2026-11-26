<?php

namespace think\facade;

use Illuminate\Support\Facades\Cookie as LaravelCookie;

class Cookie
{
    public static function get(string $name = '', mixed $default = null): mixed
    {
        if ($name === '') {
            return request()->cookie();
        }
        return request()->cookie($name, $default);
    }

    public static function set(string $name, mixed $value = '', int|array|null $option = null): void
    {
        $minutes = is_int($option) ? (int) ceil($option / 60) : 60 * 24;
        LaravelCookie::queue($name, (string) $value, $minutes);
    }

    public static function delete(string $name): void
    {
        LaravelCookie::queue(LaravelCookie::forget($name));
    }

    public static function has(string $name): bool
    {
        return request()->hasCookie($name);
    }
}
