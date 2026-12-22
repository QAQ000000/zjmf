<?php

namespace think\facade;

use think\Validate as BaseValidate;

/** @method static bool isEmail(mixed $value) */
class Validate
{
    public static function make(array $rules = [], array $message = [], array $field = []): BaseValidate
    {
        return BaseValidate::make($rules, $message, $field);
    }

    public static function __callStatic(string $method, array $args): mixed
    {
        return (new BaseValidate())->{$method}(...$args);
    }
}
