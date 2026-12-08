<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Bots\BotResponses;
use App\Http\Requests\Bots\BotChannelRequest;
use App\Http\Requests\Bots\BotToggleRequest;
use App\Services\Bots\BotChannels;
use App\Services\Bots\BotPublisher;
use Illuminate\Http\Request;

final class BotChannelsController extends AdminBaseController
{
    use BotResponses;

    public function index(BotChannels $channels) { return $this->respond($channels->all(...)); }

    public function save(string $platform, BotChannelRequest $request, BotChannels $channels)
    {
        return $this->respond(static function () use ($platform, $request, $channels) {
            $channels->save($platform, $request->validated());
            return $channels->all();
        });
    }

    public function toggle(string $platform, BotToggleRequest $request, BotChannels $channels)
    {
        return $this->respond(static function () use ($platform, $request, $channels) {
            $channels->toggle($platform, $request->boolean('enabled'));
            return $channels->all();
        });
    }

    public function test(string $platform, Request $request, BotPublisher $publisher)
    {
        return $this->respond(static fn () => ['delivery_id' => $publisher->test('admin', (int) $request->attributes->get('admin_id'), $platform)]);
    }
}
