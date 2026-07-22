<?php

use App\Http\Controllers\Api\V1\LicenseActivationController;
use App\Http\Controllers\Api\V1\LicenseDeactivationController;
use App\Http\Controllers\Api\V1\LicenseHeartbeatController;
use Illuminate\Support\Facades\Route;

Route::post(
    '/v1/activate',
    [LicenseActivationController::class, 'store'],
)
    ->middleware('throttle:license-activation')
    ->name('api.v1.activate');

Route::post(
    '/v1/heartbeat',
    [LicenseHeartbeatController::class, 'store'],
)
    ->middleware('throttle:license-heartbeat')
    ->name('api.v1.heartbeat');

Route::post(
    '/v1/deactivate',
    [LicenseDeactivationController::class, 'store'],
)
    ->middleware('throttle:license-deactivation')
    ->name('api.v1.deactivate');
