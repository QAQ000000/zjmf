<?php

namespace App\Services\Logic;

use RuntimeException;
use Throwable;

class ProductEditException extends RuntimeException
{
    public function __construct(string $message, int $status, public readonly bool $navigation = false, ?Throwable $previous = null)
    {
        parent::__construct($message, $status, $previous);
    }
}
