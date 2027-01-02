<?php

use App\Http\Controllers\Home\RedirectToClientAreaController;
use App\Http\Controllers\UpdateController;
use Illuminate\Support\Facades\Route;

Route::middleware(['cross.domain', 'admin.check'])->group(function (): void {
    Route::get('/update', [UpdateController::class, 'index'])->name('update.index');
    Route::post('/update', [UpdateController::class, 'apply'])->name('update.apply');
});

Route::get('/', RedirectToClientAreaController::class);
