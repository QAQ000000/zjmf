<?php

namespace think\facade;

use Illuminate\Support\Facades\Cache as LaravelCache;

class Cache
{
    public static function get(string $name, mixed $default = false): mixed
    {
        $val = LaravelCache::get($name);
        return $val === null ? $default : $val;
    }

    public static function set(string $name, mixed $value, int|\DateInterval|null $expire = null): bool
    {
        if ($expire === 0 || $expire === null) {
            return LaravelCache::forever($name, $value);
        }
        return LaravelCache::put($name, $value, $expire);
    }

    public static function rm(string $name): bool
    {
        return LaravelCache::forget($name);
    }

    public static function has(string $name): bool
    {
        return LaravelCache::has($name);
    }

    public static function clear(): bool
    {
        return LaravelCache::flush();
    }

    public static function inc(string $name, int $step = 1): int|bool
    {
        return LaravelCache::increment($name, $step);
    }

    public static function dec(string $name, int $step = 1): int|bool
    {
        return LaravelCache::decrement($name, $step);
    }

    public static function __callStatic(string $method, array $args): mixed
    {
        return LaravelCache::{$method}(...$args);
    }
}
