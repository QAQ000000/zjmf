<?php

namespace App\Services\Dcim\Physical;

use App\Services\Logic\Dcim;
use Closure;

/** Preserve the original driver's state, private queries and legacy helper resolution. */
final readonly class DcimContext
{
    public function __construct(
        public Dcim $driver,
        private Closure $directory,
        private Closure $physicalHostQueryCallback,
        private Closure $whmcsHostIdCallback,
        private array $effects,
    ) {}

    public function viewDirectory()
    {
        return ($this->directory)();
    }

    public function physicalHostQuery(...$arguments)
    {
        return ($this->physicalHostQueryCallback)(...$arguments);
    }

    public function whmcsHostId(...$arguments)
    {
        return ($this->whmcsHostIdCallback)(...$arguments);
    }

    public function active_log_final(...$arguments)
    {
        return ($this->effects['active_log_final'])(...$arguments);
    }

    public function zjmfCurl(...$arguments)
    {
        return ($this->effects['zjmfCurl'])(...$arguments);
    }

    public function whmcsCurlPost(...$arguments)
    {
        return ($this->effects['whmcsCurlPost'])(...$arguments);
    }

    public function commonCurl(...$arguments)
    {
        return ($this->effects['commonCurl'])(...$arguments);
    }

    public function pushHostInfo(...$arguments)
    {
        return ($this->effects['pushHostInfo'])(...$arguments);
    }

    public function time(...$arguments)
    {
        return ($this->effects['time'])(...$arguments);
    }

    public function date(...$arguments)
    {
        return ($this->effects['date'])(...$arguments);
    }

    public function file_put_contents(...$arguments)
    {
        return ($this->effects['file_put_contents'])(...$arguments);
    }

    public function curl_init(...$arguments)
    {
        return ($this->effects['curl_init'])(...$arguments);
    }

    public function curl_setopt(...$arguments)
    {
        return ($this->effects['curl_setopt'])(...$arguments);
    }

    public function curl_exec(...$arguments)
    {
        return ($this->effects['curl_exec'])(...$arguments);
    }

    public function curl_errno(...$arguments)
    {
        return ($this->effects['curl_errno'])(...$arguments);
    }

    public function curl_error(...$arguments)
    {
        return ($this->effects['curl_error'])(...$arguments);
    }

    public function curl_getinfo(...$arguments)
    {
        return ($this->effects['curl_getinfo'])(...$arguments);
    }

    public function curl_close(...$arguments)
    {
        return ($this->effects['curl_close'])(...$arguments);
    }
}
