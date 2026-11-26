<?php

namespace think\console;

class Input
{
    public function __construct(protected array $args = [], protected array $options = [])
    {
    }

    public function getArgument(string $name): mixed
    {
        return $this->args[$name] ?? null;
    }

    public function getOption(string $name): mixed
    {
        return $this->options[$name] ?? null;
    }
}
