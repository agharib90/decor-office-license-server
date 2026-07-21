<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\LicenseController;
use App\Http\Controllers\ProductController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('vendor.dashboard')
        : redirect()->route('login');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('/login', [AuthenticatedSessionController::class, 'store']);
});

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware(['auth', 'vendor.portal'])
    ->prefix('vendor')
    ->name('vendor.')
    ->group(function () {
        Route::view('/', 'vendor.dashboard')
            ->name('dashboard');

        Route::resource('customers', CustomerController::class)
            ->except(['destroy']);

        Route::resource('licenses', LicenseController::class)
            ->except(['destroy']);

        Route::prefix('catalog')
            ->name('catalog.')
            ->group(function () {
                Route::resource('products', ProductController::class)
                    ->except(['destroy']);
            });
    });
