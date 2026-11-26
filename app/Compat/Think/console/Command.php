<?php

namespace think\console;

class Command
{
    protected string $name = '';

    public function __construct(?string $name = null)
    {
        if ($name !== null) {
            $this->name = $name;
        }
        $this->configure();
    }

    protected function configure()
    {
    }

    protected function setName(string $name): static
    {
        $this->name = $name;
        return $this;
    }

    protected function execute(Input $input, Output $output)
    {
        return 0;
    }
}
