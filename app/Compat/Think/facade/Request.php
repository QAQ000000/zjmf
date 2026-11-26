<?php

namespace think\facade;

use think\Request as ThinkRequest;

class Request
{
    public static function instance(): ThinkRequest
    {
        return new ThinkRequest();
    }

    public static function __callStatic(string $method, array $args): mixed
    {
        return (new ThinkRequest())->{$method}(...$args);
    }
}
