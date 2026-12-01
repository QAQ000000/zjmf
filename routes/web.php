<?php

use App\Http\Controllers\Home\RedirectToClientAreaController;
use Illuminate\Support\Facades\Route;

Route::get('/', RedirectToClientAreaController::class);
