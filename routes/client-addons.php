<?php

use App\Http\Controllers\Client\HostAddOnsController;
use App\Http\Middleware\ClientCheck;
use App\Http\Middleware\RequireContactPermission;
use Illuminate\Support\Facades\Route;

Route::prefix('hosts/{id}')->whereNumber('id')->middleware(ClientCheck::class)->group(function () {
    Route::middleware(RequireContactPermission::class.':products')->group(function () {
        Route::get('addons', [HostAddOnsController::class, 'show']);
        Route::get('nat', [HostAddOnsController::class, 'nat']);
    });
    Route::middleware(RequireContactPermission::class.':orders')->group(function () {
        Route::post('addons/flow', [HostAddOnsController::class, 'flow']);
        Route::post('addons/reinstall', [HostAddOnsController::class, 'reinstallOrder']);
    });
});
