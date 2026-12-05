<?php

namespace App\Services\Provisioning\Modules;

use App\Services\Logic\Provision;
use Closure;

/** Read mutable legacy state at the point of use and retain original overrides. */
final readonly class ModuleContext
{
    public function __construct(
        public Provision $provision,
        private Closure $primaryDirectory,
        private Closure $publicDirectory,
        private Closure $maxOptions,
        private Closure $options,
        private Closure $support,
        private Closure $otherParameters,
        private Closure $authorize,
        private Closure $log,
        private Closure $upstream,
    ) {}

    public function primaryDirectory()
    {
        return ($this->primaryDirectory)();
    }

    public function publicDirectory()
    {
        return ($this->publicDirectory)();
    }

    public function maxOptions()
    {
        return ($this->maxOptions)();
    }

    public function options()
    {
        return ($this->options)();
    }

    public function support()
    {
        return ($this->support)();
    }

    public function otherParameters()
    {
        return ($this->otherParameters)();
    }

    public function authorize(...$arguments)
    {
        return ($this->authorize)(...$arguments);
    }

    public function log(...$arguments)
    {
        return ($this->log)(...$arguments);
    }

    public function upstream(...$arguments)
    {
        return ($this->upstream)(...$arguments);
    }
}
