<?php

namespace App\Services\System;

use Illuminate\Redis\RedisManager;

final class RuntimeRedisConnection
{
    public static function manager(string $name): RedisManager
    {
        // Keep diagnostic timeouts off the application's shared connections.
        $config = config('database.redis', []);
        $limits = [
            'timeout' => 1.0, 'read_timeout' => 1.0, 'read_write_timeout' => 1.0,
            'persistent' => false, 'retry_interval' => 0, 'max_retries' => 0,
        ];
        $config['options'] = array_replace($config['options'] ?? [], $limits);
        $connection = $config[$name] ?? null;
        if (is_array($connection)) {
            $config[$name] = array_replace($connection, $limits, [
                'options' => array_replace($connection['options'] ?? [], $limits),
            ]);
        }

        return new RedisManager(app(), $config['client'] ?? 'phpredis', $config);
    }
}
