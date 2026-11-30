<?php

namespace App\Http\Controllers\Client;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ApplicationController
{
    public function __invoke(Request $request): Response
    {
        // Missing hashed assets must remain 404 instead of receiving the HTML shell.
        if (str_starts_with((string) $request->route('path'), 'assets/')
            || preg_match('/\.[a-zA-Z0-9]{1,8}$/D', (string) $request->route('path'))) {
            abort(404);
        }
        $entry = public_path('client/index.html');
        if (! is_file($entry)) {
            return response('Client application has not been built.', 503, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        return response()->file($entry, ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-cache']);
    }
}
