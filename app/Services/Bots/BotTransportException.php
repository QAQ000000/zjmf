<?php

namespace App\Services\Bots;

use RuntimeException;

final class BotTransportException extends RuntimeException
{
    public function __construct(public readonly int $status = 0, public readonly int $retryAfter = 0)
    {
        parent::__construct('机器人平台请求失败，请检查配置或连接', $status);
    }
}
