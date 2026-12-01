<?php

namespace App\Http\Controllers\Home;

use Illuminate\Http\RedirectResponse;

final class RedirectToClientAreaController
{
    public function __invoke(): RedirectResponse
    {
        return redirect('/clientarea');
    }
}
