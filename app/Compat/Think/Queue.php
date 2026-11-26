<?php

namespace think;

use Illuminate\Support\Facades\Queue as LaravelQueue;

class Queue
{
    public static function push(string $job, mixed $data = '', ?string $queue = null): mixed
    {
        return LaravelQueue::push($job, $data, $queue);
    }

    public static function later(int $delay, string $job, mixed $data = '', ?string $queue = null): mixed
    {
        return LaravelQueue::later($delay, $job, $data, $queue);
    }
}
