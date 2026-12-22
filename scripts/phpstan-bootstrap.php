<?php

use App\Providers\ZjmfServiceProvider;
use Illuminate\Foundation\Application;

// Register the same legacy model and logic names as production, without booting the HTTP kernel.
(new class(new Application(dirname(__DIR__))) extends ZjmfServiceProvider
{
    public function register(): void
    {
        $this->registerLegacyAliases();
    }
})->register();
