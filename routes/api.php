<?php

use App\Http\Controllers\Api\V1\LicenseActivationController;
use Illuminate\Support\Facades\Route;

Route::post(
    '/v1/activate',
    [LicenseActivationController::class, 'store'],
)
    ->middleware('throttle:license-activation')
    ->name('api.v1.activate');
