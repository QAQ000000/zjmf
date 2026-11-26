<?php

namespace think\console;

class Output
{
    /** @var callable|null */
    protected $writer;

    public function __construct(?callable $writer = null)
    {
        $this->writer = $writer;
    }

    public function writeln(string|iterable $messages): void
    {
        foreach ((array) $messages as $msg) {
            if ($this->writer !== null) {
                ($this->writer)((string) $msg);
            } else {
                echo $msg . PHP_EOL;
            }
        }
    }

    public function write(string|iterable $messages): void
    {
        $this->writeln($messages);
    }
}
