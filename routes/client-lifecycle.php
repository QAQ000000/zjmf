<?php

use App\Http\Controllers\Client\ClientHostLifecycleController;
use App\Http\Middleware\ClientCheck;
use App\Http\Middleware\RequireContactPermission;
use Illuminate\Support\Facades\Route;

Route::middleware([ClientCheck::class, RequireContactPermission::class.':products'])->group(function () {
    Route::get('hosts/{id}/billing', [ClientHostLifecycleController::class, 'billing'])
        ->middleware(RequireContactPermission::class.':invoices')->whereNumber('id');
    Route::get('hosts/{id}/reinstall/status', [ClientHostLifecycleController::class, 'status'])->whereNumber('id');
    Route::middleware(RequireContactPermission::class.':manageproducts')->group(function () {
        Route::get('hosts/{id}/reinstall/options', [ClientHostLifecycleController::class, 'options'])->whereNumber('id');
        Route::post('hosts/{id}/reinstall/cancel', [ClientHostLifecycleController::class, 'cancel'])->whereNumber('id');
        Route::post('hosts/{id}/reinstall/resume', [ClientHostLifecycleController::class, 'resume'])->whereNumber('id');
    });
});
