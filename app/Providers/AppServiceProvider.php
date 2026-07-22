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
    }
}
