<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\License;
use App\Models\LicenseEvent;
use App\Models\LicenseInstallation;
use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\LicenseCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class LicenseDomainFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_license_and_entitlement_relations_work(): void
    {
        $this->seed(LicenseCatalogSeeder::class);

        $customer = $this->createCustomer();
        $product = Product::query()
            ->where('code', 'decor-office')
            ->firstOrFail();
        $plan = Plan::query()
            ->where('code', 'professional')
            ->firstOrFail();

        $license = License::query()->create([
            'license_id' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'plan_id' => $plan->id,
            'license_model' =>
                License::MODEL_SUBSCRIPTION,
            'status' => License::STATUS_ACTIVE,
            'max_users' => 7,
            'starts_at' => now(),
            'expires_at' => now()->addYear(),
            'grace_ends_at' => now()->addYear()->addDays(7),
            'metadata' => ['source' => 'test'],
        ]);

        $license->modules()->sync(
            $plan->modules()->pluck('modules.id'),
        );

        $this->assertTrue(
            $license->customer->is($customer),
        );
        $this->assertTrue(
            $license->product->is($product),
        );
        $this->assertTrue(
            $license->plan->is($plan),
        );
        $this->assertSame(
            7,
            $license->modules()->count(),
        );
        $this->assertSame(
            ['source' => 'test'],
            $license->metadata,
        );
        $this->assertTrue(
            $customer->licenses->first()->is($license),
        );
    }

    public function test_installation_and_event_audit_relations_work(): void
    {
        $license = $this->createLicense();
        $actor = User::factory()->create();

        $installation = LicenseInstallation::query()->create([
            'license_id' => $license->id,
            'installation_id' => (string) Str::uuid(),
            'status' =>
                LicenseInstallation::STATUS_ACTIVE,
            'machine_name' => 'office-pc',
            'application_version' => '1.0.0',
            'activated_at' => now(),
            'first_seen_at' => now(),
            'last_seen_at' => now(),
            'last_ip_address' => '127.0.0.1',
            'metadata' => ['channel' => 'offline'],
        ]);

        $event = LicenseEvent::query()->create([
            'license_id' => $license->id,
            'license_installation_id' =>
                $installation->id,
            'actor_id' => $actor->id,
            'event_type' => 'license_created',
            'outcome' =>
                LicenseEvent::OUTCOME_SUCCESS,
            'source' => LicenseEvent::SOURCE_PORTAL,
            'request_id' => (string) Str::uuid(),
            'ip_address' => '127.0.0.1',
            'message' => 'License created.',
            'context' => ['plan' => 'basic'],
            'occurred_at' => now(),
        ]);

        $this->assertTrue(
            $installation->license->is($license),
        );
        $this->assertTrue(
            $event->license->is($license),
        );
        $this->assertTrue(
            $event->installation->is($installation),
        );
        $this->assertTrue(
            $event->actor->is($actor),
        );
        $this->assertSame(
            ['plan' => 'basic'],
            $event->context,
        );
        $this->assertSame(
            1,
            $license->installations()->count(),
        );
        $this->assertSame(
            1,
            $license->events()->count(),
        );
    }

    public function test_custom_license_can_store_selected_modules(): void
    {
        $this->seed(LicenseCatalogSeeder::class);

        $license = $this->createLicense('custom');

        $selectedModules = $license->product
            ->modules()
            ->whereIn('code', [
                'clients',
                'projects',
                'inventory',
            ])
            ->pluck('modules.id');

        $license->modules()->sync($selectedModules);

        $this->assertSame(
            ['clients', 'inventory', 'projects'],
            $license->modules()
                ->orderBy('code')
                ->pluck('code')
                ->all(),
        );
    }

    public function test_external_identifiers_are_unique(): void
    {
        $license = $this->createLicense();
        $installationId = (string) Str::uuid();

        LicenseInstallation::query()->create([
            'license_id' => $license->id,
            'installation_id' => $installationId,
            'status' =>
                LicenseInstallation::STATUS_ACTIVE,
        ]);

        $this->expectException(
            \Illuminate\Database\QueryException::class,
        );

        LicenseInstallation::query()->create([
            'license_id' => $license->id,
            'installation_id' => $installationId,
            'status' =>
                LicenseInstallation::STATUS_ACTIVE,
        ]);
    }

    private function createCustomer(): Customer
    {
        return Customer::query()->create([
            'customer_code' => 'CUS-' . Str::upper(
                Str::random(8),
            ),
            'name' => 'عميل تجريبي',
            'email' => Str::random(8) . '@example.com',
            'status' => Customer::STATUS_ACTIVE,
        ]);
    }

    private function createLicense(
        string $planCode = 'basic',
    ): License {
        if (Product::query()->doesntExist()) {
            $this->seed(LicenseCatalogSeeder::class);
        }

        $product = Product::query()
            ->where('code', 'decor-office')
            ->firstOrFail();
        $plan = Plan::query()
            ->where('code', $planCode)
            ->firstOrFail();

        return License::query()->create([
            'license_id' => (string) Str::uuid(),
            'customer_id' => $this->createCustomer()->id,
            'product_id' => $product->id,
            'plan_id' => $plan->id,
            'license_model' =>
                License::MODEL_SUBSCRIPTION,
            'status' => License::STATUS_TRIAL,
            'max_users' => $plan->default_max_users,
            'starts_at' => now(),
            'expires_at' => now()->addDays(7),
        ]);
    }
}