<?php

namespace think\facade;

class Session
{
    public static function get(string $name = '', mixed $default = null): mixed
    {
        if ($name === '') {
            return session()->all();
        }
        return session($name, $default);
    }

    public static function set(string $name, mixed $value = null): void
    {
        session([$name => $value]);
    }

    public static function has(string $name): bool
    {
        return session()->has($name);
    }

    public static function delete(string $name): void
    {
        session()->forget($name);
    }

    public static function clear(): void
    {
        session()->flush();
    }

    public static function init(array $config = []): void
    {
        if (session()->isStarted() === false) {
            session()->start();
        }
    }

    public static function __callStatic(string $method, array $args): mixed
    {
        return session()->{$method}(...$args);
    }
}
