<?php

use App\Http\Controllers\Admin\RuntimeStatusController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'cross.domain', 'admin.check'])
    ->prefix(config('zjmf.admin_prefix', 'admin').'/system')
    ->group(function (): void {
        Route::get('runtime-status', [RuntimeStatusController::class, 'index']);
        Route::post('refresh-site-cache', [RuntimeStatusController::class, 'refresh']);
    });
