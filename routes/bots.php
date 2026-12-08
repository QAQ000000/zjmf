<?php

use App\Http\Controllers\Admin\BotChannelsController;
use App\Http\Controllers\Admin\BotDeliveriesController;
use App\Http\Controllers\Admin\BotTemplatesController;
use App\Http\Controllers\Bots\BotBindingsController;
use App\Http\Controllers\Bots\BotWebhookController;
use App\Http\Middleware\BotOwner;
use Illuminate\Support\Facades\Route;

Route::middleware(['api'])->post('api/bots/telegram/webhook', BotWebhookController::class);
Route::middleware(['web', 'cross.domain', 'admin.check'])->prefix(config('zjmf.admin_prefix', 'admin').'/bots')->group(function (): void {
    Route::get('channels', [BotChannelsController::class, 'index']);
    Route::put('channels/{platform}', [BotChannelsController::class, 'save']);
    Route::post('channels/{platform}/toggle', [BotChannelsController::class, 'toggle']);
    Route::post('channels/{platform}/test', [BotChannelsController::class, 'test']);
    Route::get('deliveries', [BotDeliveriesController::class, 'index']);
    Route::get('templates/{id}', [BotTemplatesController::class, 'show']);
    Route::put('templates/{id}', [BotTemplatesController::class, 'save']);
    Route::post('templates/{id}/preview', [BotTemplatesController::class, 'preview']);
});
foreach (['client' => 'bots', 'admin' => config('zjmf.admin_prefix', 'admin').'/me/bots'] as $type => $prefix) {
    Route::middleware(['web', 'cross.domain', $type === 'admin' ? 'admin.check' : 'zjmf.check', BotOwner::class.':'.$type])
        ->prefix($prefix)->group(function (): void {
            Route::get('bindings', [BotBindingsController::class, 'index']);
            Route::post('{platform}/challenges', [BotBindingsController::class, 'challenge']);
            Route::get('challenges/{id}', [BotBindingsController::class, 'status']);
            Route::post('challenges/{id}/confirm', [BotBindingsController::class, 'confirm']);
            Route::put('{platform}/binding', [BotBindingsController::class, 'update']);
            Route::delete('{platform}/binding', [BotBindingsController::class, 'delete']);
            Route::post('{platform}/test', [BotBindingsController::class, 'test']);
        });
}
