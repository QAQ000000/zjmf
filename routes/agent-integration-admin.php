<?php

use App\Http\Controllers\Admin\AgentIntegrationController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'cross.domain', 'admin.check'])
    ->prefix(config('zjmf.admin_prefix', 'admin').'/system/agent-integration')
    ->controller(AgentIntegrationController::class)
    ->group(function (): void {
        Route::get('/', 'index');
        Route::put('enabled', 'toggle');
        Route::post('tokens', 'store');
        Route::put('tokens/{id}', 'update')->where('id', '[0-9]{1,18}');
        Route::post('tokens/{id}/rotate', 'rotate')->where('id', '[0-9]{1,18}');
        Route::delete('tokens/{id}', 'revoke')->where('id', '[0-9]{1,18}');
        Route::get('audit', 'audit');
    });
