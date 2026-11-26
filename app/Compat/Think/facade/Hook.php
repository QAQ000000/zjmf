<?php

namespace think\facade;

use App\Services\PluginManager;

class Hook
{
    public static function listen(string $tag, mixed $params = null, bool $once = false): mixed
    {
        $results = app(PluginManager::class)->hook($tag, $params);
        return $once ? ($results[0] ?? null) : $results;
    }

    public static function exec(string|array|object $class, mixed $tag = '', mixed $params = null): mixed
    {
        if (is_array($class)) {
            [$class, $method] = count($class) >= 2 ? [$class[0], $class[1]] : [reset($class), 'run'];
            if (is_string($class) && class_exists($class)) {
                $instance = app($class);
                if (method_exists($instance, $method)) {
                    return $instance->{$method}($params ?? $tag);
                }
            }
            return null;
        }
        if (is_string($class) && class_exists($class)) {
            $instance = app($class);
            if (method_exists($instance, 'run')) {
                return $instance->run($params ?? $tag);
            }
        }
        return null;
    }
}
