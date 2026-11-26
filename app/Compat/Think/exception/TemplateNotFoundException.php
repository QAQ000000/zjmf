<?php

namespace think\exception;

class TemplateNotFoundException extends \RuntimeException
{
    protected string $template = '';

    public function __construct(string $message, string $template = '')
    {
        $this->template = $template;
        parent::__construct($message);
    }

    public function getTemplate(): string
    {
        return $this->template;
    }
}
