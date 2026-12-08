<?php

namespace App\Http\Controllers\Bots;

use App\Http\Controllers\Controller;
use App\Http\Requests\Bots\BotBindingRequest;
use App\Services\Bots\BotBindings;
use App\Services\Bots\BotPublisher;
use Illuminate\Http\Request;

final class BotBindingsController extends Controller
{
    use BotResponses;

    public function index(Request $request, BotBindings $bindings)
    {
        return $this->respond(fn () => $bindings->listing(...$this->owner($request)));
    }

    public function challenge(string $platform, Request $request, BotBindings $bindings)
    {
        return $this->respond(fn () => $bindings->challenge($platform, ...$this->owner($request)));
    }

    public function status(string $id, Request $request, BotBindings $bindings)
    {
        return $this->respond(fn () => $bindings->status($id, ...$this->owner($request)));
    }

    public function confirm(string $id, Request $request, BotBindings $bindings)
    {
        return $this->respond(fn () => $bindings->confirm($id, ...$this->owner($request)));
    }

    public function update(string $platform, BotBindingRequest $request, BotBindings $bindings)
    {
        return $this->respond(fn () => $bindings->update($platform, ...[...$this->owner($request), $request->validated()]));
    }

    public function delete(string $platform, Request $request, BotBindings $bindings)
    {
        return $this->respond(fn () => $bindings->delete($platform, ...$this->owner($request)));
    }

    public function test(string $platform, Request $request, BotPublisher $publisher)
    {
        return $this->respond(fn () => ['delivery_id' => $publisher->test(...[...$this->owner($request), $platform])]);
    }

    private function owner(Request $request): array
    {
        return [$request->attributes->get('bot_owner_type'), (int) $request->attributes->get('bot_owner_id')];
    }
}
