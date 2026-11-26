<?php

namespace think\exception;

class ValidateException extends \RuntimeException
{
    protected mixed $error;

    public function __construct(mixed $error)
    {
        $this->error = $error;
        parent::__construct(is_array($error) ? implode('; ', $error) : (string) $error);
    }

    public function getError(): mixed
    {
        return $this->error;
    }
}
