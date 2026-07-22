<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for(
            'license-activation',
            function (Request $request): array {
                $licenseId = Str::lower(
                    trim((string) $request->input('license_id')),
                );

                return [
                    Limit::perMinute(10)
                        ->by('activation-ip:'.$request->ip()),
                    Limit::perMinute(5)
                        ->by(
                            'activation-license:'
                            .hash('sha256', $licenseId),
                        ),
                ];
            },
        );

        RateLimiter::for(
            'license-heartbeat',
            function (Request $request): array {
                $installationId = Str::lower(
                    trim(
                        (string) $request->input(
                            'installation_id',
                        ),
                    ),
                );

                return [
                    Limit::perMinute(60)
                        ->by('heartbeat-ip:'.$request->ip()),
                    Limit::perMinute(10)
                        ->by(
                            'heartbeat-installation:'
                            .hash(
                                'sha256',
                                $installationId,
                            ),
                        ),
                ];
            },
        );
        RateLimiter::for(
            'license-deactivation',
            function (Request $request): array {
                $installationId = Str::lower(
                    trim(
                        (string) $request->input(
                            'installation_id',
                        ),
                    ),
                );

                return [
                    Limit::perMinute(60)
                        ->by(
                            'deactivation-ip:'
                            .$request->ip(),
                        ),
                    Limit::perMinute(5)
                        ->by(
                            'deactivation-installation:'
                            .hash(
                                'sha256',
                                $installationId,
                            ),
                        ),
                ];
            },
        );
    }
}
