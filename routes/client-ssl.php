<?php

use App\Http\Controllers\Client\SslController;
use App\Http\Middleware\ClientCheck;
use App\Http\Middleware\RequireContactPermission;
use Illuminate\Support\Facades\Route;

Route::middleware([ClientCheck::class, RequireContactPermission::class.':products'])->group(function () {
    Route::get('hosts/{id}/ssl', [SslController::class, 'show'])->whereNumber('id');
    Route::middleware(RequireContactPermission::class.':manageproducts')->group(function () {
        Route::post('hosts/{id}/ssl/actions/{action}', [SslController::class, 'action'])->whereNumber('id');
        Route::get('hosts/{id}/ssl/download', [SslController::class, 'download'])->whereNumber('id');
    });
});
