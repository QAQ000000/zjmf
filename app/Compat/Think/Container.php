<?php

namespace think;

class Container
{
    public static function get(string $abstract, array $vars = [], bool $newInstance = false): mixed
    {
        if ($abstract === 'app') {
            return app();
        }
        return $newInstance ? app()->makeWith($abstract, $vars) : app($abstract);
    }

    public static function pull(string $abstract, array $vars = []): mixed
    {
        return static::get($abstract, $vars);
    }
}
