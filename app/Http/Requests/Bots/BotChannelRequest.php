<?php

namespace App\Http\Requests\Bots;

final class BotChannelRequest extends BotRequest
{
    public function rules(): array
    {
        return ['token' => ['sometimes', 'nullable', 'string', 'max:256'],
            'mode' => ['required', 'in:polling,webhook'], 'webhook_url' => ['sometimes', 'string', 'max:2048']];
    }
}
