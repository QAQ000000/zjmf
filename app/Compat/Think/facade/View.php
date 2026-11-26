<?php

namespace think\facade;

use think\View as BaseView;

class View
{
    public static function init(array $config = []): BaseView
    {
        return BaseView::init($config);
    }

    public static function __callStatic(string $method, array $args): mixed
    {
        return (new BaseView())->{$method}(...$args);
    }
}
