<?php

namespace App\Http\Requests\Bots;

use App\Services\Bots\BotBindings;

final class BotBindingRequest extends BotRequest
{
    public function rules(): array
    {
        $keys = array_keys(BotBindings::defaults($this->attributes->get('bot_owner_type', 'client')));
        return ['enabled' => ['sometimes', 'boolean'], 'preferences' => ['sometimes', 'array:'.implode(',', $keys)],
            ...array_fill_keys(array_map(static fn ($key) => 'preferences.'.$key, $keys), ['sometimes', 'boolean'])];
    }
}
