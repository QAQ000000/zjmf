<?php

use App\Http\Controllers\AlternativeLoginController;
use Illuminate\Support\Facades\Route;

foreach (['client' => 'auth', 'admin' => config('zjmf.admin_prefix', 'admin').'/auth'] as $scope => $prefix) {
    Route::middleware(['web', 'cross.domain', $scope === 'admin' ? 'admin.check' : 'user.check'])
        ->prefix($prefix)->group(function () use ($scope): void {
            foreach (['methods' => 'get', 'email-send' => 'post', 'email-verify' => 'post', 'passkey-options' => 'post',
                'passkey-verify' => 'post', 'second-send' => 'post', 'second-verify' => 'post'] as $action => $method) {
                Route::$method($action, AlternativeLoginController::class)
                    ->defaults('login_scope', $scope)->defaults('login_action', $action);
            }
        });
    Route::middleware(['web', 'cross.domain', $scope === 'admin' ? 'admin.check' : 'zjmf.check'])
        ->prefix($scope === 'admin' ? config('zjmf.admin_prefix', 'admin').'/me/passkeys' : 'security/passkeys')
        ->group(function () use ($scope): void {
            foreach (['list' => ['get', ''], 'register-options' => ['post', 'options'], 'register' => ['post', ''],
                'rename' => ['put', '{id}'], 'delete' => ['delete', '{id}']] as $action => [$method, $path]) {
                Route::$method($path, AlternativeLoginController::class)->whereNumber('id')
                    ->defaults('login_scope', $scope)->defaults('login_action', $action);
            }
        });
}
