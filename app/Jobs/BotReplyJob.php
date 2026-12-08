<?php

namespace App\Jobs;

use App\Services\Bots\BotDriverRegistry;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class BotReplyJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public int $timeout = 20;

    public function __construct(public int $channelId, public int $revision, public string $chatId)
    {
        $this->onQueue('bots');
    }

    public function handle(BotDriverRegistry $drivers): void
    {
        $channel = DB::table('bot_channels')->find($this->channelId);
        if (!$channel || !$channel->enabled || $channel->revision !== $this->revision) return;
        $drivers->get($channel->platform)->send(Crypt::decryptString($channel->token), $this->chatId,
            '验证成功，请返回网站确认绑定。');
    }
}
