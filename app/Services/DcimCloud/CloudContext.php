<?php

namespace App\Services\DcimCloud;

use App\Services\Logic\DcimCloud;
use Closure;

/** Keep connection state and overridable actions on the original cloud instance. */
final class CloudContext
{
    public function __construct(
        public readonly DcimCloud $cloud,
        private readonly Closure $findCloudHostCallback,
        private readonly Closure $cloudOptionSelectionsCallback,
        private readonly Closure $validCloudDetailCallback,
        private readonly Closure $directoryCallback,
        private readonly Closure $httpCodeCallback,
        private readonly Closure $setHttpCodeCallback,
        private readonly array $effects,
    ) {}

    public function findCloudHost(...$arguments)
    {
        return ($this->findCloudHostCallback)(...$arguments);
    }

    public function cloudOptionSelections(...$arguments)
    {
        return ($this->cloudOptionSelectionsCallback)(...$arguments);
    }

    public function validCloudDetail(...$arguments)
    {
        return ($this->validCloudDetailCallback)(...$arguments);
    }

    public function directory(...$arguments)
    {
        return ($this->directoryCallback)(...$arguments);
    }

    public function httpCode(...$arguments)
    {
        return ($this->httpCodeCallback)(...$arguments);
    }

    public function setHttpCode(...$arguments)
    {
        return ($this->setHttpCodeCallback)(...$arguments);
    }

    public function active_log_final(...$arguments)
    {
        return ($this->effects['active_log_final'])(...$arguments);
    }

    public function zjmfCurl(...$arguments)
    {
        return ($this->effects['zjmfCurl'])(...$arguments);
    }

    public function date(...$arguments)
    {
        return ($this->effects['date'])(...$arguments);
    }

    public function time(...$arguments)
    {
        return ($this->effects['time'])(...$arguments);
    }

    public function input(...$arguments)
    {
        return ($this->effects['input'])(...$arguments);
    }

    public function randStr(...$arguments)
    {
        return ($this->effects['randStr'])(...$arguments);
    }

    public function aesPasswordDecode(...$arguments)
    {
        return ($this->effects['aesPasswordDecode'])(...$arguments);
    }

    public function cmf_encrypt(...$arguments)
    {
        return ($this->effects['cmf_encrypt'])(...$arguments);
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
