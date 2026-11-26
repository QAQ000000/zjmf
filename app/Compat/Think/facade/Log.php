<?php

namespace think\facade;

use Illuminate\Support\Facades\Log as LaravelLog;

class Log
{
    public static function record(mixed $msg, string $type = 'info', array $context = []): void
    {
        $level = strtolower($type);
        if (!in_array($level, ['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'], true)) {
            $level = 'info';
        }
        LaravelLog::{$level}(is_string($msg) ? $msg : json_encode($msg, JSON_UNESCAPED_UNICODE), $context);
    }

    public static function write(mixed $msg, string $type = 'info'): void
    {
        static::record($msg, $type);
    }

    public static function __callStatic(string $method, array $args): mixed
    {
        return LaravelLog::{$method}(...$args);
    }
}
