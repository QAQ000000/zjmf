<?php

namespace App\Http\Controllers\Bots;

use App\Services\Bots\BotChannels;
use App\Services\Bots\BotUpdates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

final class BotWebhookController
{
    public function __invoke(Request $request, BotChannels $channels, BotUpdates $updates)
    {
        $channel = $channels->get('telegram');
        if (!$channel || !$channel->webhook_secret || !hash_equals(Crypt::decryptString($channel->webhook_secret),
            (string) $request->header('X-Telegram-Bot-Api-Secret-Token'))) {
            return response()->json(['status' => 403], 403);
        }
        if ($channel->enabled && $channel->mode === 'webhook') $updates->handle($channel, $request->json()->all(), 'webhook');
        return response()->json(['ok' => true]);
    }
}
