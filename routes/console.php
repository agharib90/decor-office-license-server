<?php

use App\Jobs\RunLicenseOperation;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::job(new RunLicenseOperation('expiry-reconciliation'))->hourly()->withoutOverlapping()->onOneServer();
Schedule::job(new RunLicenseOperation('stale-installation-report'))->dailyAt('01:05')->withoutOverlapping()->onOneServer();
Schedule::job(new RunLicenseOperation('transfer-expiry'))->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::job(new RunLicenseOperation('offline-artifact-retention'))->dailyAt('01:20')->withoutOverlapping()->onOneServer();
Schedule::job(new RunLicenseOperation('audit-export-retention'))->dailyAt('02:00')->withoutOverlapping()->onOneServer();
Schedule::job(new RunLicenseOperation('backup-verification'))->dailyAt('03:00')->withoutOverlapping()->onOneServer();
Schedule::job(new RunLicenseOperation('key-preflight'))->hourly()->withoutOverlapping()->onOneServer();
Schedule::job(new RunLicenseOperation('queue-scheduler-health'))->everyFiveMinutes()->withoutOverlapping()->onOneServer();
