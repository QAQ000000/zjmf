<?php

namespace App\Services\Bots;

use App\Services\Bots\Contracts\BotDriver;
use InvalidArgumentException;

final class BotDriverRegistry
{
    public function all(): array
    {
        return ['telegram' => ['label' => 'Telegram', 'driver' => TelegramDriver::class]];
    }

    public function get(string $platform): BotDriver
    {
        $class = $this->all()[$platform]['driver'] ?? throw new InvalidArgumentException('机器人平台不存在');
        return app($class);
    }
}
