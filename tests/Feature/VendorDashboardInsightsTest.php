<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\License;
use App\Models\LicenseEvent;
use App\Models\LicenseInstallation;
use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class VendorDashboardInsightsTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_displays_real_operational_counts(): void
    {
        $user = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        [$activeLicense, $activeCustomer] =
            $this->createLicenseFixture(
                'ACTIVE',
                Customer::STATUS_ACTIVE,
                License::STATUS_ACTIVE,
            );

        $this->createLicenseFixture(
            'GRACE',
            Customer::STATUS_SUSPENDED,
            License::STATUS_GRACE,
        );

        $onlineInstallation =
            $activeLicense->installations()->create([
                'installation_id' => (string) Str::uuid(),
                'status' =>
                    LicenseInstallation::STATUS_ACTIVE,
                'machine_name' => 'ONLINE-SERVER',
                'last_seen_at' => now()->subMinutes(10),
            ]);

        $offlineInstallation =
            $activeLicense->installations()->create([
                'installation_id' => (string) Str::uuid(),
                'status' =>
                    LicenseInstallation::STATUS_ACTIVE,
                'machine_name' => 'OFFLINE-SERVER',
                'last_seen_at' => now()->subDays(2),
            ]);

        $activeLicense->installations()->create([
            'installation_id' => (string) Str::uuid(),
            'status' =>
                LicenseInstallation::STATUS_DISABLED,
            'machine_name' => 'DISABLED-SERVER',
            'last_seen_at' => now()->subHour(),
        ]);

        $activeLicense->installations()->create([
            'installation_id' => (string) Str::uuid(),
            'status' =>
                LicenseInstallation::STATUS_REVOKED,
            'machine_name' => 'REVOKED-SERVER',
            'last_seen_at' => now()->subHour(),
            'revoked_at' => now()->subHour(),
        ]);

        LicenseEvent::query()->create([
            'customer_id' => $activeCustomer->id,
            'license_id' => $activeLicense->id,
            'license_installation_id' =>
                $onlineInstallation->id,
            'event_type' => 'heartbeat.succeeded',
            'outcome' => LicenseEvent::OUTCOME_SUCCESS,
            'source' => LicenseEvent::SOURCE_API,
            'message' => 'أحدث نشاط ناجح',
            'occurred_at' => now(),
        ]);

        LicenseEvent::query()->create([
            'customer_id' => $activeCustomer->id,
            'license_id' => $activeLicense->id,
            'license_installation_id' =>
                $offlineInstallation->id,
            'event_type' => 'heartbeat.failed',
            'outcome' => LicenseEvent::OUTCOME_FAILURE,
            'source' => LicenseEvent::SOURCE_API,
            'message' => 'فشل حديث',
            'occurred_at' => now()->subHour(),
        ]);

        $this->actingAs($user)
            ->get(route('vendor.dashboard'))
            ->assertOk()
            ->assertViewIs('vendor.dashboard')
            ->assertViewHas('customerStats', [
                'total' => 2,
                'active' => 1,
                'suspended' => 1,
            ])
            ->assertViewHas('licenseStats', [
                'total' => 2,
                'trial' => 0,
                'active' => 1,
                'grace' => 1,
                'read_only' => 0,
                'suspended' => 0,
                'expired' => 0,
            ])
            ->assertViewHas('installationStats', [
                'total' => 4,
                'active' => 2,
                'disabled' => 1,
                'revoked' => 1,
                'transferred' => 0,
                'offline' => 1,
            ])
            ->assertViewHas('recentFailureCount', 1)
            ->assertSee('أحدث نشاط ناجح')
            ->assertSee('فشل حديث')
            ->assertSee('لم تتصل خلال 24 ساعة');
    }

    public function test_dashboard_orders_recent_events_and_counts_only_recent_failures(): void
    {
        $user = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
            'is_active' => true,
        ]);

        [$license, $customer] =
            $this->createLicenseFixture(
                'EVENTS',
                Customer::STATUS_ACTIVE,
                License::STATUS_ACTIVE,
            );

        $installation = $license->installations()->create([
            'installation_id' => (string) Str::uuid(),
            'status' => LicenseInstallation::STATUS_ACTIVE,
            'machine_name' => 'EVENT-SERVER',
            'last_seen_at' => now(),
        ]);

        LicenseEvent::query()->create([
            'customer_id' => $customer->id,
            'license_id' => $license->id,
            'license_installation_id' => $installation->id,
            'event_type' => 'activation.failed',
            'outcome' => LicenseEvent::OUTCOME_FAILURE,
            'source' => LicenseEvent::SOURCE_API,
            'message' => 'فشل قديم',
            'occurred_at' => now()->subDays(2),
        ]);

        LicenseEvent::query()->create([
            'customer_id' => $customer->id,
            'license_id' => $license->id,
            'license_installation_id' => $installation->id,
            'event_type' => 'heartbeat.succeeded',
            'outcome' => LicenseEvent::OUTCOME_SUCCESS,
            'source' => LicenseEvent::SOURCE_API,
            'message' => 'الحدث الأقدم',
            'occurred_at' => now()->subMinutes(20),
        ]);

        LicenseEvent::query()->create([
            'customer_id' => $customer->id,
            'license_id' => $license->id,
            'license_installation_id' => $installation->id,
            'event_type' => 'deactivation.failed',
            'outcome' => LicenseEvent::OUTCOME_FAILURE,
            'source' => LicenseEvent::SOURCE_API,
            'message' => 'الحدث الأحدث',
            'occurred_at' => now()->subMinutes(5),
        ]);

        $response = $this->actingAs($user)
            ->get(route('vendor.dashboard'))
            ->assertOk()
            ->assertViewHas('recentFailureCount', 1);

        $events = $response->viewData('recentEvents');

        $this->assertSame(
            'الحدث الأحدث',
            $events->first()->message,
        );

        $response->assertSeeInOrder([
            'الحدث الأحدث',
            'الحدث الأقدم',
            'فشل قديم',
        ]);
    }


    private function createLicenseFixture(
        string $suffix,
        string $customerStatus,
        string $licenseStatus,
    ): array {
        $normalized = Str::lower($suffix);

        $customer = Customer::query()->create([
            'customer_code' => "CUS-DASH-{$suffix}",
            'name' => "عميل لوحة التحكم {$suffix}",
            'status' => $customerStatus,
        ]);

        $product = Product::query()->create([
            'code' => "decor-office-{$normalized}",
            'name_ar' => "ديكور أوفيس {$suffix}",
            'name_en' => "Decor Office {$suffix}",
            'is_active' => true,
        ]);

        $plan = Plan::query()->create([
            'product_id' => $product->id,
            'code' => "professional-{$normalized}",
            'name_ar' => "الاحترافية {$suffix}",
            'name_en' => "Professional {$suffix}",
            'default_max_users' => 10,
            'is_custom' => false,
            'is_active' => true,
        ]);

        $license = License::query()->create([
            'license_id' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'plan_id' => $plan->id,
            'license_model' =>
                License::MODEL_SUBSCRIPTION,
            'status' => $licenseStatus,
            'max_users' => 10,
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addYear(),
            'grace_ends_at' =>
                $licenseStatus === License::STATUS_GRACE
                    ? now()->addDays(7)
                    : null,
        ]);

        return [$license, $customer];
    }
}
