<?php

namespace App\Services\System;

use Illuminate\Queue\Connectors\RedisConnector;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Support\Facades\Queue;
use Throwable;

final class RuntimeQueueStatus
{
    private const QUEUES = [
        'default', 'billing', 'provision', 'mail', 'sms', 'SendActivationMarketing', 'bots', 'autoCreate',
        'sendActivationMailBase', 'sendActivationMail',
    ];

    public function read(): array
    {
        $name = config('queue.default');
        $config = config('queue.connections.'.$name, []);
        $driver = $config['driver'] ?? $name;
        $unavailable = ['driver' => $driver, 'available' => false, 'queues' => []];
        if (!in_array($driver, ['database', 'redis'], true)) {
            return $unavailable;
        }

        $names = array_values(array_unique([$config['queue'] ?? 'default', ...self::QUEUES]));
        $now = now()->timestamp;

        try {
            $queues = $driver === 'database'
                ? $this->database(Queue::connection($name), $config['table'], $names, $now)
                : $this->redis($name, $config, $names, $now);
        } catch (Throwable) {
            return $unavailable;
        }

        return ['driver' => $driver, 'available' => true, 'queues' => $queues];
    }

    private function database(DatabaseQueue $queue, string $table, array $names, int $now): array
    {
        $keys = array_map($queue->getQueue(...), $names);
        $counts = $queue->getDatabase()->table($table)
            ->useWritePdo()
            ->whereIn('queue', $keys)
            ->select('queue')
            ->selectRaw('SUM(CASE WHEN reserved_at IS NULL AND available_at <= ? THEN 1 ELSE 0 END) AS pending_count', [$now])
            ->selectRaw('SUM(CASE WHEN reserved_at IS NULL AND available_at > ? THEN 1 ELSE 0 END) AS delayed_count', [$now])
            ->selectRaw('SUM(CASE WHEN reserved_at IS NOT NULL THEN 1 ELSE 0 END) AS reserved_count')
            ->selectRaw('MIN(CASE WHEN reserved_at IS NULL AND available_at <= ? THEN available_at END) AS oldest', [$now])
            ->groupBy('queue')
            ->get()->keyBy('queue');

        return array_map(fn ($name, $key) => $this->metrics(
            $name,
            (int) ($counts[$key]->pending_count ?? 0),
            (int) ($counts[$key]->delayed_count ?? 0),
            (int) ($counts[$key]->reserved_count ?? 0),
            $counts[$key]->oldest ?? null,
            $now,
        ), $names, $keys);
    }

    private function redis(string $name, array $config, array $names, int $now): array
    {
        $manager = RuntimeRedisConnection::manager($config['connection'] ?? 'default');
        $queue = (new RedisConnector($manager))->connect($config);
        $queue->setConnectionName($name);
        $queue->setContainer(app());
        $queues = [];
        foreach ($names as $queueName) {
            $pending = $queue->pendingSize($queueName);
            // Redis has no ready-since timestamp, so Laravel reads the head job's creation time.
            $queues[] = $this->metrics(
                $queueName,
                $pending,
                $queue->delayedSize($queueName),
                $queue->reservedSize($queueName),
                $pending > 0 ? $queue->creationTimeOfOldestPendingJob($queueName) : null,
                $now,
            );
        }

        return $queues;
    }

    private function metrics(string $name, int $pending, int $delayed, int $reserved, mixed $oldest, int $now): array
    {
        $timestamp = is_int($oldest) || is_string($oldest)
            ? filter_var($oldest, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $now]])
            : false;

        return [
            'name' => $name,
            'pending' => $pending,
            'delayed' => $delayed,
            'reserved' => $reserved,
            'oldest_wait_seconds' => $pending > 0 && $timestamp !== false ? $now - $timestamp : null,
        ];
    }
}
