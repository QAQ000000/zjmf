<?php

namespace App\Services\Cron;

use Closure;

/** Keep task audit writes on the original command instance. */
final readonly class CronTaskContext
{
    public function __construct(private Closure $audit) {}

    public function audit(...$arguments)
    {
        return ($this->audit)(...$arguments);
    }
}
