<?php

namespace App\Services\AgentIntegration\Business;

use RuntimeException;

final class ToolFailure extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }
}
