<?php

namespace App\Jobs;

use App\Services\Notifications\NotificationQueueCredentials;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Queue\Job as LaravelJob;
use RuntimeException;
use think\queue\Job as ThinkQueueJob;

/**
 * Adapter that executes legacy ThinkPHP queue jobs (fire(\think\queue\Job $job, $data))
 * inside Laravel's queue worker.
 */
class LegacyThinkJob
{
    public function fire(LaravelJob $laravelJob, array $payload): void
    {
        $jobClass = $payload['job'] ?? '';
        if (!is_string($jobClass) || $jobClass === '' || !class_exists($jobClass)) {
            $name = is_string($jobClass) ? $jobClass : get_debug_type($jobClass);
            $laravelJob->fail(new RuntimeException('Legacy queue class not found: '.$name));
            return;
        }

        try {
            $instance = app($jobClass);
        } catch (BindingResolutionException $error) {
            $laravelJob->fail(new RuntimeException('Cannot resolve legacy queue class: '.$jobClass, 0, $error));
            return;
        }

        $data = NotificationQueueCredentials::legacy($jobClass, $payload['data'] ?? [], false);
        if (method_exists($instance, 'fire') && is_callable([$instance, 'fire'])) {
            $instance->fire(new ThinkQueueJob($laravelJob), $data);
        } elseif (method_exists($instance, 'handle') && is_callable([$instance, 'handle'])) {
            $instance->handle($data);
            $laravelJob->delete();
        } else {
            $laravelJob->fail(new RuntimeException('Legacy queue class has no callable fire or handle method: '.$jobClass));
        }
    }
}
