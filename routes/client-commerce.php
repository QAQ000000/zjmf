<?php

use App\Http\Controllers\Client\CommerceController;
use App\Http\Controllers\Client\DedicatedChartsController;
use App\Http\Middleware\ClientCheck;
use App\Http\Middleware\ClientUserCheck;
use App\Http\Middleware\RequireContactPermission;
use Illuminate\Support\Facades\Route;

Route::prefix('commerce')->middleware(ClientUserCheck::class)->group(function () {
    Route::get('catalog', [CommerceController::class, 'catalog']);
    Route::get('products/{product}/configuration', [CommerceController::class, 'configuration'])->whereNumber('product');
    Route::post('products/{product}/quote', [CommerceController::class, 'quote'])->whereNumber('product');
    Route::get('cart', [CommerceController::class, 'cart']);
    Route::post('cart/items', [CommerceController::class, 'add']);
    Route::get('cart/items/{position}', [CommerceController::class, 'editPage'])->whereNumber('position');
    Route::put('cart/items/{position}', [CommerceController::class, 'edit'])->whereNumber('position');
    Route::put('cart/items/{position}/quantity', [CommerceController::class, 'quantity'])->whereNumber('position');
    Route::delete('cart/items/{position}', [CommerceController::class, 'remove'])->whereNumber('position');
    Route::delete('cart', [CommerceController::class, 'clear']);
    Route::post('cart/promotion', [CommerceController::class, 'promotion']);
    Route::delete('cart/promotion', [CommerceController::class, 'removePromotion']);
});
Route::prefix('commerce')->middleware(ClientCheck::class)->group(function () {
    Route::post('cart/checkout', [CommerceController::class, 'checkout'])
        ->middleware(RequireContactPermission::class.':orders');
    Route::prefix('invoices/{invoice}')->whereNumber('invoice')->middleware(RequireContactPermission::class.':invoices')->group(function () {
        Route::get('', [CommerceController::class, 'invoice']);
        Route::post('payment', [CommerceController::class, 'payment']);
        Route::get('status', [CommerceController::class, 'status']);
        Route::post('balance', [CommerceController::class, 'balance']);
        Route::delete('balance', [CommerceController::class, 'removeBalance']);
        Route::post('credit', [CommerceController::class, 'credit']);
    });
});

Route::prefix('hosts/{id}/module/traffic')->whereNumber('id')
    ->middleware([ClientCheck::class, RequireContactPermission::class.':products'])->group(function () {
        Route::get('ports', [DedicatedChartsController::class, 'ports']);
        Route::get('', [DedicatedChartsController::class, 'chart']);
    });
