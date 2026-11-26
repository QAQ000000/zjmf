<?php

namespace think;

class Exception extends \Exception
{
    protected array $data = [];

    public function setData(string $label, array $data): void
    {
        $this->data[$label] = $data;
    }

    public function getData(): array
    {
        return $this->data;
    }
}
