<?php

namespace App\Support;

use Illuminate\Http\Request;

final class AdminRequestInput
{
    public static function all(Request $request): array
    {
        // Keep route parameters as defaults for endpoints that accepted both sources.
        return array_merge($request->route()?->parameters() ?? [], $request->all());
    }
}
