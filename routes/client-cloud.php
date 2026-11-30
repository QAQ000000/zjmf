<?php

use App\Http\Controllers\Client\CloudPanelController;
use App\Http\Middleware\ClientCheck;
use App\Http\Middleware\RequireContactPermission;
use Illuminate\Support\Facades\Route;

Route::middleware([ClientCheck::class, RequireContactPermission::class.':products'])->group(function () {
    Route::get('hosts/{id}/cloud/security-groups/{group}/rules', [CloudPanelController::class, 'rules'])->whereNumber(['id', 'group']);
    Route::get('hosts/{id}/cloud/{section}', [CloudPanelController::class, 'show'])->whereNumber('id');
    Route::post('hosts/{id}/cloud/actions/{action}', [CloudPanelController::class, 'action'])->whereNumber('id')
        ->middleware(RequireContactPermission::class.':manageproducts');
});
