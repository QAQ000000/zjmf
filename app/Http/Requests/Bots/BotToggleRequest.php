<?php

namespace App\Http\Requests\Bots;

final class BotToggleRequest extends BotRequest
{
    public function rules(): array { return ['enabled' => ['required', 'boolean']]; }
}
