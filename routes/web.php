<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\LicenseArtifactController;
use App\Http\Controllers\LicenseController;
use App\Http\Controllers\LicenseInstallationController;
use App\Http\Controllers\LicenseTransferController;
use App\Http\Controllers\ModuleController;
use App\Http\Controllers\OfflineActivationRequestController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\VendorDashboardController;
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
        Route::get('/', VendorDashboardController::class)
            ->name('dashboard');

        Route::resource('customers', CustomerController::class)
            ->except(['destroy']);

        Route::resource('licenses', LicenseController::class)
            ->except(['destroy']);

        Route::get(
            'licenses/{license}/artifacts/{issuance}/download',
            [LicenseArtifactController::class, 'download'],
        )->middleware('vendor.permission:license_artifact_download')
            ->name('licenses.artifacts.download');

        Route::post(
            'licenses/{license}/artifacts/{issuance}/reissue',
            [LicenseArtifactController::class, 'reissue'],
        )->middleware('vendor.permission:license_artifact_reissue')
            ->name('licenses.artifacts.reissue');

        Route::get(
            'offline-activation-requests',
            [OfflineActivationRequestController::class, 'index'],
        )->name('offline-activation-requests.index');

        Route::get(
            'offline-activation-requests/create',
            [OfflineActivationRequestController::class, 'create'],
        )->name('offline-activation-requests.create');

        Route::post(
            'offline-activation-requests',
            [OfflineActivationRequestController::class, 'store'],
        )->name('offline-activation-requests.store');

        Route::get(
            'offline-activation-requests/{offlineActivationRequest}',
            [OfflineActivationRequestController::class, 'show'],
        )->name('offline-activation-requests.show');

        Route::post(
            'offline-activation-requests/{offlineActivationRequest}/issue',
            [OfflineActivationRequestController::class, 'issue'],
        )->name('offline-activation-requests.issue');

        Route::post(
            'offline-activation-requests/{offlineActivationRequest}/rebind',
            [OfflineActivationRequestController::class, 'rebind'],
        )->middleware('vendor.permission:same_device_rebind_approve')
            ->name('offline-activation-requests.rebind');

        Route::get(
            'offline-activation-requests/{offlineActivationRequest}/download',
            [OfflineActivationRequestController::class, 'download'],
        )->middleware('vendor.permission:license_artifact_download')
            ->name('offline-activation-requests.download');

        Route::get('licenses/{license}/installations/create', [LicenseInstallationController::class, 'create'])
            ->name('licenses.installations.create');
        Route::post('licenses/{license}/installations', [LicenseInstallationController::class, 'store'])
            ->name('licenses.installations.store');
        Route::get('installations/{installation}', [LicenseInstallationController::class, 'show'])
            ->name('installations.show');
        Route::patch('installations/{installation}/disable', [LicenseInstallationController::class, 'disable'])
            ->name('installations.disable');
        Route::patch('installations/{installation}/reactivate', [LicenseInstallationController::class, 'reactivate'])
            ->name('installations.reactivate');
        Route::patch('installations/{installation}/revoke', [LicenseInstallationController::class, 'revoke'])
            ->middleware('vendor.permission:license_revoke')
            ->name('installations.revoke');

        Route::get('transfers', [LicenseTransferController::class, 'index'])
            ->middleware('vendor.permission:transfer_review')
            ->name('transfers.index');
        Route::get('transfers/{transfer}', [LicenseTransferController::class, 'show'])
            ->middleware('vendor.permission:transfer_review')
            ->name('transfers.show');
        Route::post('transfers/{transfer}/approve', [LicenseTransferController::class, 'approve'])
            ->middleware('vendor.permission:transfer_approve')
            ->name('transfers.approve');
        Route::post('transfers/{transfer}/reject', [LicenseTransferController::class, 'reject'])
            ->middleware('vendor.permission:transfer_approve')
            ->name('transfers.reject');

        Route::prefix('catalog')->name('catalog.')
            ->group(function () {
                Route::resource('products', ProductController::class)
                    ->except(['destroy']);

                Route::get(
                    'products/{product}/modules',
                    [ModuleController::class, 'index'],
                )->name('products.modules.index');

                Route::get(
                    'products/{product}/modules/create',
                    [ModuleController::class, 'create'],
                )->name('products.modules.create');

                Route::post(
                    'products/{product}/modules',
                    [ModuleController::class, 'store'],
                )->name('products.modules.store');

                Route::get(
                    'modules/{module}',
                    [ModuleController::class, 'show'],
                )->name('modules.show');

                Route::get(
                    'modules/{module}/edit',
                    [ModuleController::class, 'edit'],
                )->name('modules.edit');

                Route::match(
                    ['put', 'patch'],
                    'modules/{module}',
                    [ModuleController::class, 'update'],
                )->name('modules.update');

                Route::get(
                    'products/{product}/plans',
                    [PlanController::class, 'index'],
                )->name('products.plans.index');

                Route::get(
                    'products/{product}/plans/create',
                    [PlanController::class, 'create'],
                )->name('products.plans.create');

                Route::post(
                    'products/{product}/plans',
                    [PlanController::class, 'store'],
                )->name('products.plans.store');

                Route::get(
                    'plans/{plan}',
                    [PlanController::class, 'show'],
                )->name('plans.show');

                Route::get(
                    'plans/{plan}/edit',
                    [PlanController::class, 'edit'],
                )->name('plans.edit');

                Route::match(
                    ['put', 'patch'],
                    'plans/{plan}',
                    [PlanController::class, 'update'],
                )->name('plans.update');
            });
    });
