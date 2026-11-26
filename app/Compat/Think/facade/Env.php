<?php

namespace think\facade;

class Env
{
    public static function get(string $name = '', mixed $default = null): mixed
    {
        if ($name === '') {
            return $_ENV;
        }
        return env($name, $default);
    }
}
