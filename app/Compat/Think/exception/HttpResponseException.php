<?php

namespace think\exception;

use Symfony\Component\HttpFoundation\Response;

class HttpResponseException extends \RuntimeException
{
    protected mixed $response;

    public function __construct(mixed $response)
    {
        $this->response = $response;
        parent::__construct('HttpResponseException');
    }

    public function getResponse(): mixed
    {
        return $this->response;
    }
}
