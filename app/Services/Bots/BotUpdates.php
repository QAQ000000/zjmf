<?php

namespace App\Services\Bots;

use App\Jobs\BotReplyJob;
use Illuminate\Support\Facades\DB;

final class BotUpdates
{
    public function __construct(private readonly BotDriverRegistry $drivers) {}

    public function handle(object $expected, array $update, string $mode): bool
    {
        $updateId = $update['update_id'] ?? null;
        if (!is_int($updateId) || $updateId < 0) return false;
        return DB::transaction(function () use ($expected, $update, $updateId, $mode): bool {
            $channel = DB::table('bot_channels')->where('id', $expected->id)->lockForUpdate()->first();
            if (!$channel || !$channel->enabled || $channel->mode !== $mode || $channel->revision !== $expected->revision
                || $channel->bot_id !== $expected->bot_id) return false;
            $fresh = DB::table('bot_updates')->insertOrIgnore(['channel_id' => $channel->id, 'bot_id' => $channel->bot_id,
                'update_id' => $updateId, 'created_at' => time()]);
            if ($fresh) $this->verifyChallenge($channel, $update);
            if ($mode === 'polling') DB::table('bot_channels')->where('id', $channel->id)->update(['offset' => max($channel->offset, $updateId + 1)]);
            return true;
        });
    }

    private function verifyChallenge(object $channel, array $update): void
    {
        $message = $this->drivers->get($channel->platform)->bindingMessage($update, $channel->username);
        if ($message === null) return;
        $challenge = DB::table('bot_challenges')->where('channel_id', $channel->id)->where('token_hash', hash('sha256', $message['secret']))
            ->where('status', 'pending')->where('channel_revision', $channel->revision)->where('expires_at', '>', time())->lockForUpdate()->first();
        if (!$challenge || !BotBindings::activeOwner($challenge->owner_type, $challenge->owner_id)) return;
        DB::table('bot_challenges')->where('id', $challenge->id)->update(['status' => 'verified',
            'external_id' => $message['external_id'], 'chat_id' => $message['chat_id'], 'display_name' => $message['display_name']]);
        BotReplyJob::dispatch($channel->id, $channel->revision, $message['chat_id'])->afterCommit();
    }
}
