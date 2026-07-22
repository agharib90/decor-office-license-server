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
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class LicenseInstallationManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_open_installation_management(): void
    {
        [$license] = $this->makeLicense();

        $this->get(route('vendor.licenses.installations.create', $license))
            ->assertRedirect(route('login'));
    }

    public function test_admin_can_register_manual_installation_and_audit(): void
    {
        $admin = $this->admin();
        [$license, $customer] = $this->makeLicense();

        $response = $this->actingAs($admin)->post(
            route('vendor.licenses.installations.store', $license),
            [
                'machine_name' => ' OFFICE-SERVER-01 ',
                'application_version' => ' 1.0.0 ',
                'last_ip_address' => '192.168.1.10',
            ],
        );

        $installation = LicenseInstallation::query()->firstOrFail();

        $response->assertRedirect(route('vendor.installations.show', $installation));
        $this->assertSame(LicenseInstallation::STATUS_ACTIVE, $installation->status);
        $this->assertSame('OFFICE-SERVER-01', $installation->machine_name);
        $this->assertSame('1.0.0', $installation->application_version);
        $this->assertNull($installation->last_seen_at);
        $this->assertTrue(Str::isUuid($installation->installation_id));

        $event = LicenseEvent::query()
            ->where('event_type', 'installation.created')
            ->firstOrFail();

        $this->assertSame($customer->id, $event->customer_id);
        $this->assertSame($license->id, $event->license_id);
        $this->assertSame($installation->id, $event->license_installation_id);
        $this->assertSame($admin->id, $event->actor_id);
    }

    public function test_manual_installation_validates_machine_and_ip(): void
    {
        $admin = $this->admin();
        [$license] = $this->makeLicense();

        $this->actingAs($admin)->post(
            route('vendor.licenses.installations.store', $license),
            ['machine_name' => ' ', 'last_ip_address' => 'invalid'],
        )->assertSessionHasErrors(['machine_name', 'last_ip_address']);

        $this->assertDatabaseCount('license_installations', 0);
    }

    public function test_show_page_displays_details_and_activity(): void
    {
        $admin = $this->admin();
        [$license] = $this->makeLicense();
        $installation = $this->installation($license);

        $installation->events()->create([
            'customer_id' => $license->customer_id,
            'license_id' => $license->id,
            'actor_id' => $admin->id,
            'event_type' => 'installation.created',
            'outcome' => LicenseEvent::OUTCOME_SUCCESS,
            'source' => LicenseEvent::SOURCE_PORTAL,
            'message' => 'تم تسجيل التثبيت.',
            'occurred_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('vendor.installations.show', $installation))
            ->assertOk()
            ->assertSee($installation->installation_id)
            ->assertSee('OFFICE-SERVER-01')
            ->assertSee('تم تسجيل التثبيت.');
    }

    public function test_admin_can_disable_and_reactivate_installation(): void
    {
        $admin = $this->admin();
        [$license] = $this->makeLicense();
        $installation = $this->installation($license);

        $this->actingAs($admin)
            ->patch(route('vendor.installations.disable', $installation))
            ->assertRedirect();

        $this->assertSame(
            LicenseInstallation::STATUS_DISABLED,
            $installation->fresh()->status,
        );

        $this->actingAs($admin)
            ->patch(route('vendor.installations.reactivate', $installation))
            ->assertRedirect();

        $this->assertSame(
            LicenseInstallation::STATUS_ACTIVE,
            $installation->fresh()->status,
        );

        $this->assertDatabaseHas('license_events', [
            'license_installation_id' => $installation->id,
            'event_type' => 'installation.disabled',
        ]);
        $this->assertDatabaseHas('license_events', [
            'license_installation_id' => $installation->id,
            'event_type' => 'installation.reactivated',
        ]);
    }

    public function test_admin_can_revoke_installation_and_revocation_is_terminal(): void
    {
        $admin = $this->admin();
        [$license] = $this->makeLicense();
        $installation = $this->installation($license);

        $this->actingAs($admin)
            ->patch(route('vendor.installations.revoke', $installation))
            ->assertRedirect();

        $installation->refresh();

        $this->assertSame(LicenseInstallation::STATUS_REVOKED, $installation->status);
        $this->assertNotNull($installation->revoked_at);

        $this->actingAs($admin)
            ->from(route('vendor.installations.show', $installation))
            ->patch(route('vendor.installations.reactivate', $installation))
            ->assertRedirect(route('vendor.installations.show', $installation))
            ->assertSessionHasErrors('installation');

        $this->assertSame(
            LicenseInstallation::STATUS_REVOKED,
            $installation->fresh()->status,
        );
    }

    public function test_license_page_links_to_installation_management(): void
    {
        $admin = $this->admin();
        [$license] = $this->makeLicense();
        $installation = $this->installation($license);

        $this->actingAs($admin)
            ->get(route('vendor.licenses.show', $license))
            ->assertOk()
            ->assertSee(route('vendor.licenses.installations.create', $license), false)
            ->assertSee(route('vendor.installations.show', $installation), false);
    }

    public function test_installation_delete_route_is_not_registered(): void
    {
        $this->assertFalse(Route::has('vendor.installations.destroy'));
    }

    private function admin(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }

    private function makeLicense(): array
    {
        $customer = Customer::query()->create([
            'customer_code' => 'CUS-INSTALL',
            'name' => 'عميل التثبيت',
            'status' => Customer::STATUS_ACTIVE,
        ]);

        $product = Product::query()->create([
            'code' => 'decor-office',
            'name_ar' => 'ديكور أوفيس',
            'name_en' => 'Decor Office',
            'is_active' => true,
        ]);

        $plan = Plan::query()->create([
            'product_id' => $product->id,
            'code' => 'professional',
            'name_ar' => 'الاحترافية',
            'default_max_users' => 10,
            'is_custom' => false,
            'is_active' => true,
        ]);

        $license = License::query()->create([
            'license_id' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'plan_id' => $plan->id,
            'license_model' => License::MODEL_SUBSCRIPTION,
            'status' => License::STATUS_ACTIVE,
            'max_users' => 10,
            'starts_at' => now(),
            'expires_at' => now()->addYear(),
        ]);

        return [$license, $customer];
    }

    private function installation(License $license): LicenseInstallation
    {
        return $license->installations()->create([
            'installation_id' => (string) Str::uuid(),
            'status' => LicenseInstallation::STATUS_ACTIVE,
            'machine_name' => 'OFFICE-SERVER-01',
            'application_version' => '1.0.0',
            'activated_at' => now(),
        ]);
    }
}
