<?php

namespace Tests\Support;

use App\Services\System\RuntimeProcessStatus;
use Throwable;

final class FakeRuntimeProcessStatus extends RuntimeProcessStatus
{
    public int $captures = 0;

    public function __construct(private readonly ?Throwable $failure = null) {}

    public function capture(string $proc = '/proc'): void
    {
        $this->captures++;
        if ($this->failure !== null) {
            throw $this->failure;
        }
    }
}
