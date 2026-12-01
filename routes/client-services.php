<?php

use App\Http\Controllers\Client\TransfersController;
use App\Http\Controllers\Client\HostPresentationController;
use App\Http\Middleware\ClientCheck;
use App\Http\Middleware\RequireContactPermission;
use Illuminate\Support\Facades\Route;

Route::middleware([ClientCheck::class, RequireContactPermission::class.':products'])->group(function () {
    Route::get('hosts/{id}/presentation', [HostPresentationController::class, 'show'])->whereNumber('id');
    Route::get('hosts/{id}/panel', [HostPresentationController::class, 'panel'])->whereNumber('id');
});

Route::middleware([ClientCheck::class, RequireContactPermission::class.':manageproducts'])->group(function () {
    Route::get('transfers', [TransfersController::class, 'index']);
    Route::get('transfers/options', [TransfersController::class, 'options']);
    Route::post('transfers/recipient', [TransfersController::class, 'recipient']);
    Route::post('transfers', [TransfersController::class, 'store']);
    Route::post('transfers/{id}/accept', [TransfersController::class, 'accept'])->whereNumber('id');
    Route::post('transfers/{id}/refuse', [TransfersController::class, 'refuse'])->whereNumber('id');
    Route::post('transfers/{id}/cancel', [TransfersController::class, 'cancel'])->whereNumber('id');
});
