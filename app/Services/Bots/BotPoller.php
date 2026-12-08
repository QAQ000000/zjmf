<?php

namespace App\Services\Bots;

use Illuminate\Support\Facades\Crypt;

final class BotPoller
{
    public function __construct(private readonly BotChannels $channels, private readonly BotDriverRegistry $drivers,
        private readonly BotUpdates $updates) {}

    public function once(string $platform): int
    {
        $channel = $this->channels->get($platform);
        if (!$channel || !$channel->enabled || $channel->mode !== 'polling') return 0;
        $count = 0;
        foreach ($this->drivers->get($platform)->receive(Crypt::decryptString($channel->token), $channel->offset) as $update) {
            if (!is_array($update) || !$this->updates->handle($channel, $update, 'polling')) break;
            $count++;
        }
        return $count;
    }
}
