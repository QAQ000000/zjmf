<?php

namespace think\queue;

use Illuminate\Contracts\Queue\Job as LaravelJob;

/**
 * ThinkPHP 5.1 think\queue\Job compatibility wrapper around Laravel's Queue Job.
 */
class Job
{
    public function __construct(protected ?LaravelJob $job = null)
    {
    }

    public function delete(): void
    {
        $this->job?->delete();
    }

    public function release(int $delay = 0): void
    {
        $this->job?->release($delay);
    }

    public function attempts(): int
    {
        return $this->job ? $this->job->attempts() : 1;
    }

    public function isDeleted(): bool
    {
        return $this->job ? $this->job->isDeleted() : false;
    }

    public function getJobId(): string|int|null
    {
        return $this->job?->getJobId();
    }

    public function getQueue(): string
    {
        return $this->job ? (string) $this->job->getQueue() : 'default';
    }

    public function getRawBody(): string
    {
        return $this->job ? $this->job->getRawBody() : '';
    }

    public function __call(string $method, array $args): mixed
    {
        if ($this->job && method_exists($this->job, $method)) {
            return $this->job->{$method}(...$args);
        }
        return null;
    }
}
