<?php

namespace think;

use App\Jobs\LegacyThinkJob;
use App\Services\Notifications\NotificationQueueCredentials;
use Illuminate\Support\Facades\Queue as LaravelQueue;

class Queue
{
    public static function push(string $job, mixed $data = '', ?string $queue = null): mixed
    {
        if (class_exists($job) && method_exists($job, 'fire')) {
            return LaravelQueue::push(LegacyThinkJob::class, ['job' => $job, 'data' => NotificationQueueCredentials::legacy($job, $data, true)], $queue);
        }
        return LaravelQueue::push($job, $data, $queue);
    }

    public static function later(int $delay, string $job, mixed $data = '', ?string $queue = null): mixed
    {
        if (class_exists($job) && method_exists($job, 'fire')) {
            return LaravelQueue::later($delay, LegacyThinkJob::class, ['job' => $job, 'data' => NotificationQueueCredentials::legacy($job, $data, true)], $queue);
        }
        return LaravelQueue::later($delay, $job, $data, $queue);
    }
}
