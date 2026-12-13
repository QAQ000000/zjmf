<?php

namespace App\Services\System;

use App\Services\Cron\DailyCronStepState;
use App\Services\Logic\PaidInvoiceDispatches;
use Illuminate\Redis\RedisManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class RuntimeStatus
{
    public function __construct(private readonly RuntimeProcessStatus $processes) {}

    public function read(): array
    {
        $store = config('cache.default');
        $cache = config("cache.stores.$store", []);

        return [
            'cache_driver' => $cache['driver'] ?? $store,
            'redis' => $this->redis($cache),
            'opcache' => $this->opcache(),
            'processes' => $this->processes->read(),
            'operations' => $this->operations(),
        ];
    }

    private function operations(): array
    {
        $table = 'paid_invoice_dispatches';
        $hasStatus = Schema::hasColumn($table, 'status');

        return [
            'stalled_queued' => $hasStatus && Schema::hasColumn($table, 'next_dispatch_at')
                ? app(PaidInvoiceDispatches::class)->stalledQueued()->count() : null,
            'failed_fulfillment' => $hasStatus ? DB::table($table)->where('status', 'failed')->count() : null,
            'failed_daily_steps' => Schema::hasColumns('configuration', ['setting', 'value'])
                ? count(app(DailyCronStepState::class)->failedSteps()) : null,
        ];
    }

    private function redis(array $cache): array
    {
        if (($cache['driver'] ?? null) !== 'redis') {
            return ['status' => 'unused'];
        }

        $name = $cache['connection'] ?? 'default';
        $config = config('database.redis');
        $connection = $config[$name] ?? null;
        if (!is_array($connection)) {
            return ['status' => 'unreachable'];
        }

        // Use a separate connection with short timeouts without altering application Redis.
        $limits = [
            'timeout' => 1.0, 'read_timeout' => 1.0, 'read_write_timeout' => 1.0,
            'persistent' => false, 'retry_interval' => 0, 'max_retries' => 0,
        ];
        $config['options'] = array_replace($config['options'] ?? [], $limits);
        $config[$name] = array_replace($connection, $limits, [
            'options' => array_replace($connection['options'] ?? [], $limits),
        ]);
        $manager = new RedisManager(app(), $config['client'] ?? 'phpredis', $config);

        try {
            $start = hrtime(true);
            $redis = $manager->connection($name);
            $pong = $redis->command('ping');
            if ($pong !== true && strtoupper(ltrim((string) $pong, '+')) !== 'PONG') {
                return ['status' => 'unreachable'];
            }
            $result = [
                'status' => 'connected',
                'latency_ms' => round((hrtime(true) - $start) / 1e6, 2),
                'used_bytes' => null,
                'limit_bytes' => null,
            ];
        } catch (Throwable) {
            return ['status' => 'unreachable'];
        }

        try {
            $info = $redis->command('info', ['memory']);
            $memory = $info['Memory'] ?? $info;
            $result['used_bytes'] = isset($memory['used_memory']) ? (int) $memory['used_memory'] : null;
            $result['limit_bytes'] = isset($memory['maxmemory']) ? (int) $memory['maxmemory'] : null;
        } catch (Throwable) {
            // INFO can be denied while normal Redis operations are allowed.
        }

        return $result;
    }

    private function opcache(): array
    {
        if (!extension_loaded('Zend OPcache')) {
            return ['status' => 'missing'];
        }

        if (!ini_get('opcache.enable') || (PHP_SAPI === 'cli' && !ini_get('opcache.enable_cli'))) {
            return ['status' => 'disabled'];
        }

        // OPcache may restrict which entry script can read its status.
        $status = function_exists('opcache_get_status') ? @opcache_get_status(false) : false;
        if (!is_array($status)) {
            return ['status' => 'unavailable'];
        }
        if (empty($status['opcache_enabled'])) {
            return ['status' => 'disabled'];
        }

        $memory = $status['memory_usage'];
        return [
            'status' => 'running',
            'used_bytes' => $memory['used_memory'],
            'total_bytes' => $memory['used_memory'] + $memory['free_memory'] + $memory['wasted_memory'],
            'cached_scripts' => $status['opcache_statistics']['num_cached_scripts'],
            'hit_rate' => round($status['opcache_statistics']['opcache_hit_rate'], 2),
        ];
    }
}
