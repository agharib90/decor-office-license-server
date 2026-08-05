<?php

use App\Http\Controllers\Api\V1\LicenseActivationController;
use App\Http\Controllers\Api\V1\LicenseDeactivationController;
use App\Http\Controllers\Api\V1\LicenseHeartbeatController;
use App\Http\Controllers\Api\V2\CommercialLicenseController;
use App\Http\Controllers\Api\V2\LicenseTransferController;
use App\Http\Controllers\LicenseHealthController;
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

Route::post(
    '/v2/activate',
    [CommercialLicenseController::class, 'activate'],
)
    ->middleware('throttle:license-activation')
    ->name('api.v2.activate');

Route::post(
    '/v2/heartbeat',
    [CommercialLicenseController::class, 'heartbeat'],
)
    ->middleware('throttle:license-heartbeat')
    ->name('api.v2.heartbeat');

Route::post(
    '/v2/deactivate',
    [CommercialLicenseController::class, 'deactivate'],
)
    ->middleware('throttle:license-deactivation')
    ->name('api.v2.deactivate');

Route::post(
    '/v2/transfers',
    [LicenseTransferController::class, 'store'],
)
    ->middleware('throttle:license-activation')
    ->name('api.v2.transfers.store');

Route::post(
    '/v2/transfers/status',
    [LicenseTransferController::class, 'status'],
)
    ->middleware('throttle:license-heartbeat')
    ->name('api.v2.transfers.status');

Route::get('/health/live', [LicenseHealthController::class, 'live'])->name('api.health.live');
Route::get('/health/ready', [LicenseHealthController::class, 'ready'])->name('api.health.ready');
