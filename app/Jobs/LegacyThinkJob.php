<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\Job as LaravelJob;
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
        $data = $payload['data'] ?? [];
        if ($jobClass === '' || !class_exists($jobClass)) {
            $laravelJob->delete();
            return;
        }

        $instance = app($jobClass);
        $tpJob = new ThinkQueueJob($laravelJob);
        if (method_exists($instance, 'fire')) {
            $instance->fire($tpJob, $data);
        } elseif (method_exists($instance, 'handle')) {
            $laravelJob->delete();
            $instance->handle($data);
        } else {
            $laravelJob->delete();
        }
    }
}
