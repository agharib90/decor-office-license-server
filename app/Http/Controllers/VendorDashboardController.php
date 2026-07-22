<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\License;
use App\Models\LicenseEvent;
use App\Models\LicenseInstallation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;

class VendorDashboardController extends Controller
{
    private const OFFLINE_AFTER_HOURS = 24;

    public function __invoke(): View
    {
        $customerCounts = $this->statusCounts(
            Customer::query(),
        );
        $licenseCounts = $this->statusCounts(
            License::query(),
        );
        $installationCounts = $this->statusCounts(
            LicenseInstallation::query(),
        );

        $offlineThreshold = now()->subHours(
            self::OFFLINE_AFTER_HOURS,
        );

        $offlineInstallations = LicenseInstallation::query()
            ->where(
                'status',
                LicenseInstallation::STATUS_ACTIVE,
            )
            ->where(function (Builder $query) use (
                $offlineThreshold,
            ): void {
                $query
                    ->whereNull('last_seen_at')
                    ->orWhere(
                        'last_seen_at',
                        '<',
                        $offlineThreshold,
                    );
            })
            ->count();

        $recentFailureCount = LicenseEvent::query()
            ->where(
                'outcome',
                LicenseEvent::OUTCOME_FAILURE,
            )
            ->where(
                'occurred_at',
                '>=',
                now()->subDay(),
            )
            ->count();

        $recentEvents = LicenseEvent::query()
            ->with([
                'customer:id,customer_code,name',
                'license:id,license_id',
                'installation:id,installation_id,machine_name',
                'actor:id,name',
            ])
            ->latest('occurred_at')
            ->latest('id')
            ->limit(10)
            ->get();

        return view('vendor.dashboard', [
            'customerStats' => [
                'total' => array_sum($customerCounts),
                'active' => $customerCounts[
                    Customer::STATUS_ACTIVE
                ] ?? 0,
                'suspended' => $customerCounts[
                    Customer::STATUS_SUSPENDED
                ] ?? 0,
            ],
            'licenseStats' => [
                'total' => array_sum($licenseCounts),
                'trial' => $licenseCounts[
                    License::STATUS_TRIAL
                ] ?? 0,
                'active' => $licenseCounts[
                    License::STATUS_ACTIVE
                ] ?? 0,
                'grace' => $licenseCounts[
                    License::STATUS_GRACE
                ] ?? 0,
                'read_only' => $licenseCounts[
                    License::STATUS_READ_ONLY
                ] ?? 0,
                'suspended' => $licenseCounts[
                    License::STATUS_SUSPENDED
                ] ?? 0,
                'expired' => $licenseCounts[
                    License::STATUS_EXPIRED
                ] ?? 0,
            ],
            'installationStats' => [
                'total' => array_sum($installationCounts),
                'active' => $installationCounts[
                    LicenseInstallation::STATUS_ACTIVE
                ] ?? 0,
                'disabled' => $installationCounts[
                    LicenseInstallation::STATUS_DISABLED
                ] ?? 0,
                'revoked' => $installationCounts[
                    LicenseInstallation::STATUS_REVOKED
                ] ?? 0,
                'transferred' => $installationCounts[
                    LicenseInstallation::STATUS_TRANSFERRED
                ] ?? 0,
                'offline' => $offlineInstallations,
            ],
            'recentFailureCount' => $recentFailureCount,
            'recentEvents' => $recentEvents,
            'offlineAfterHours' =>
                self::OFFLINE_AFTER_HOURS,
        ]);
    }

    private function statusCounts(Builder $query): array
    {
        return $query
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(
                static fn (mixed $value): int =>
                    (int) $value,
            )
            ->all();
    }
}
