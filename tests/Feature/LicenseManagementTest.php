<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\License;
use App\Models\LicenseEvent;
use App\Models\LicenseInstallation;
use App\Models\Module;
use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class LicenseManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_open_license_management(): void
    {
        $this->get(route('vendor.licenses.index'))->assertRedirect(route('login'));
    }

    public function test_active_admin_can_open_search_and_filter_license_list(): void
    {
        $admin = $this->createAdmin();
        [$customer, $product, $plan] = $this->createCatalog('A');
        $license = $this->createLicense($customer, $product, $plan, ['status' => License::STATUS_SUSPENDED]);

        $this->actingAs($admin)->get(route('vendor.licenses.index', [
            'q' => $customer->customer_code,
            'status' => License::STATUS_SUSPENDED,
            'license_model' => License::MODEL_SUBSCRIPTION,
            'product_id' => $product->id,
        ]))->assertOk()->assertSee('إدارة التراخيص')->assertSee($license->license_id)->assertSee($customer->name)->assertSee($product->name_ar);
    }

    public function test_admin_can_create_license_with_modules_and_audit_event(): void
    {
        $admin = $this->createAdmin();
        [$customer, $product, $plan, $moduleA, $moduleB] = $this->createCatalog('B');

        $response = $this->actingAs($admin)->post(route('vendor.licenses.store'), [
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'plan_id' => $plan->id,
            'license_model' => License::MODEL_SUBSCRIPTION,
            'status' => License::STATUS_ACTIVE,
            'max_users' => 25,
            'starts_at' => '2026-07-21 09:00:00',
            'expires_at' => '2027-07-21 09:00:00',
            'version_entitlement' => '2026.x',
            'module_ids' => [$moduleA->id, $moduleB->id],
        ]);

        $license = License::query()->firstOrFail();
        $response->assertRedirect(route('vendor.licenses.show', $license));
        $this->assertTrue(Str::isUuid($license->license_id));
        $this->assertSame(25, $license->max_users);
        $this->assertEqualsCanonicalizing([$moduleA->id, $moduleB->id], $license->modules()->pluck('modules.id')->all());
        $this->assertDatabaseHas('license_events', [
            'customer_id' => $customer->id,
            'license_id' => $license->id,
            'actor_id' => $admin->id,
            'event_type' => 'license.created',
            'outcome' => LicenseEvent::OUTCOME_SUCCESS,
            'source' => LicenseEvent::SOURCE_PORTAL,
        ]);
    }

    public function test_plan_and_modules_must_belong_to_selected_product(): void
    {
        $admin = $this->createAdmin();
        [$customer, $product] = $this->createCatalog('C');
        [, , $otherPlan, $otherModule] = $this->createCatalog('D');

        $this->actingAs($admin)->from(route('vendor.licenses.create'))->post(route('vendor.licenses.store'), [
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'plan_id' => $otherPlan->id,
            'license_model' => License::MODEL_SUBSCRIPTION,
            'status' => License::STATUS_ACTIVE,
            'starts_at' => '2026-07-21 09:00:00',
            'expires_at' => '2027-07-21 09:00:00',
            'module_ids' => [$otherModule->id],
        ])->assertRedirect(route('vendor.licenses.create'))->assertSessionHasErrors(['plan_id', 'module_ids.0']);

        $this->assertSame(0, License::query()->count());
    }

    public function test_subscription_requires_expiry_date(): void
    {
        $admin = $this->createAdmin();
        [$customer, $product, $plan] = $this->createCatalog('E');

        $this->actingAs($admin)->from(route('vendor.licenses.create'))->post(route('vendor.licenses.store'), [
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'plan_id' => $plan->id,
            'license_model' => License::MODEL_SUBSCRIPTION,
            'status' => License::STATUS_ACTIVE,
            'starts_at' => '2026-07-21 09:00:00',
        ])->assertRedirect(route('vendor.licenses.create'))->assertSessionHasErrors('expires_at');
    }

    public function test_admin_can_update_suspend_modules_and_audit_license(): void
    {
        $admin = $this->createAdmin();
        [$customer, $product, $plan, $moduleA, $moduleB] = $this->createCatalog('F');
        $license = $this->createLicense($customer, $product, $plan);
        $license->modules()->sync([$moduleA->id]);

        $this->actingAs($admin)->put(route('vendor.licenses.update', $license), [
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'plan_id' => $plan->id,
            'license_model' => License::MODEL_SUBSCRIPTION,
            'status' => License::STATUS_SUSPENDED,
            'max_users' => 40,
            'starts_at' => '2026-07-21 09:00:00',
            'expires_at' => '2027-07-21 09:00:00',
            'module_ids' => [$moduleB->id],
        ])->assertRedirect(route('vendor.licenses.show', $license));

        $license->refresh();
        $this->assertSame(License::STATUS_SUSPENDED, $license->status);
        $this->assertSame(40, $license->max_users);
        $this->assertSame([$moduleB->id], $license->modules()->pluck('modules.id')->all());
        $this->assertDatabaseHas('license_events', [
            'customer_id' => $customer->id,
            'license_id' => $license->id,
            'actor_id' => $admin->id,
            'event_type' => 'license.suspended',
        ]);
    }

    public function test_existing_license_can_keep_suspended_customer_and_inactive_catalog_links(): void
    {
        $admin = $this->createAdmin();
        [$customer, $product, $plan, $module] = $this->createCatalog('H');
        $license = $this->createLicense($customer, $product, $plan);
        $license->modules()->sync([$module->id]);

        $customer->update(['status' => Customer::STATUS_SUSPENDED]);
        $product->update(['is_active' => false]);
        $plan->update(['is_active' => false]);
        $module->update(['is_active' => false]);

        $this->actingAs($admin)
            ->put(route('vendor.licenses.update', $license), [
                'customer_id' => $customer->id,
                'product_id' => $product->id,
                'plan_id' => $plan->id,
                'license_model' => License::MODEL_SUBSCRIPTION,
                'status' => License::STATUS_READ_ONLY,
                'max_users' => 30,
                'starts_at' => '2026-07-21 09:00:00',
                'expires_at' => '2027-07-21 09:00:00',
                'module_ids' => [$module->id],
            ])
            ->assertRedirect(route('vendor.licenses.show', $license))
            ->assertSessionHasNoErrors();

        $license->refresh();

        $this->assertSame(License::STATUS_READ_ONLY, $license->status);
        $this->assertSame(30, $license->max_users);
        $this->assertSame(
            [$module->id],
            $license->modules()->pluck('modules.id')->all(),
        );
    }
    public function test_edit_page_opens_with_suspended_customer_and_inactive_catalog_links(): void
    {
        $admin = $this->createAdmin();
        [$customer, $product, $plan, $module] = $this->createCatalog('I');
        $license = $this->createLicense($customer, $product, $plan);
        $license->modules()->sync([$module->id]);

        $customer->update(['status' => Customer::STATUS_SUSPENDED]);
        $product->update(['is_active' => false]);
        $plan->update(['is_active' => false]);
        $module->update(['is_active' => false]);

        $this->actingAs($admin)
            ->get(route('vendor.licenses.edit', $license))
            ->assertOk()
            ->assertSee($customer->name)
            ->assertSee($product->name_ar)
            ->assertSee($plan->name_ar)
            ->assertSee($module->name_ar);
    }
    public function test_license_show_page_displays_installations_modules_and_events(): void
    {
        $admin = $this->createAdmin();
        [$customer, $product, $plan, $module] = $this->createCatalog('G');
        $license = $this->createLicense($customer, $product, $plan);
        $license->modules()->sync([$module->id]);

        $license->installations()->create([
            'installation_id' => (string) Str::uuid(),
            'status' => LicenseInstallation::STATUS_ACTIVE,
            'machine_name' => 'OFFICE-SERVER-01',
            'application_version' => '1.0.0',
            'last_seen_at' => now(),
            'last_ip_address' => '192.168.1.10',
        ]);

        $license->events()->create([
            'customer_id' => $customer->id,
            'actor_id' => $admin->id,
            'event_type' => 'license.created',
            'outcome' => LicenseEvent::OUTCOME_SUCCESS,
            'source' => LicenseEvent::SOURCE_PORTAL,
            'message' => 'تم إنشاء الترخيص.',
            'occurred_at' => now(),
        ]);

        $this->actingAs($admin)->get(route('vendor.licenses.show', $license))->assertOk()->assertSee($license->license_id)->assertSee('OFFICE-SERVER-01')->assertSee($module->name_ar)->assertSee('تم إنشاء الترخيص.');
    }

    public function test_license_delete_route_is_not_registered(): void
    {
        $this->assertFalse(Route::has('vendor.licenses.destroy'));
    }

    private function createAdmin(): User
    {
        return User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
    }

    private function createCatalog(string $suffix): array
    {
        $customer = Customer::query()->create(['customer_code' => "CUS-{$suffix}", 'name' => "عميل {$suffix}", 'status' => Customer::STATUS_ACTIVE]);
        $product = Product::query()->create(['code' => "PRODUCT-{$suffix}", 'name_ar' => "منتج {$suffix}", 'name_en' => "Product {$suffix}", 'is_active' => true]);
        $plan = Plan::query()->create(['product_id' => $product->id, 'code' => "PLAN-{$suffix}", 'name_ar' => "خطة {$suffix}", 'name_en' => "Plan {$suffix}", 'default_max_users' => 20, 'is_custom' => false, 'is_active' => true]);
        $moduleA = Module::query()->create(['product_id' => $product->id, 'code' => "MODULE-{$suffix}-A", 'name_ar' => "وحدة {$suffix} أ", 'name_en' => "Module {$suffix} A", 'sort_order' => 1, 'is_active' => true]);
        $moduleB = Module::query()->create(['product_id' => $product->id, 'code' => "MODULE-{$suffix}-B", 'name_ar' => "وحدة {$suffix} ب", 'name_en' => "Module {$suffix} B", 'sort_order' => 2, 'is_active' => true]);
        $plan->modules()->sync([$moduleA->id, $moduleB->id]);

        return [$customer, $product, $plan, $moduleA, $moduleB];
    }

    private function createLicense(Customer $customer, Product $product, Plan $plan, array $overrides = []): License
    {
        return License::query()->create(array_merge([
            'license_id' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'plan_id' => $plan->id,
            'license_model' => License::MODEL_SUBSCRIPTION,
            'status' => License::STATUS_ACTIVE,
            'max_users' => 20,
            'starts_at' => now(),
            'expires_at' => now()->addYear(),
        ], $overrides));
    }
}
