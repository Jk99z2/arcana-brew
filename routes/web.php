<?php

use App\Http\Controllers\MenuController;
use Illuminate\Support\Facades\Route;

// The admin panel (/admin) is registered by App\Providers\Filament\AdminPanelProvider
Route::get('/', [MenuController::class, 'index'])->name('home');
