<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\License;
use App\Models\LicenseInstallation;
use App\Models\Plan;
use App\Models\Product;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class LicenseAuthorityRetentionTest extends TestCase
{
    use RefreshDatabase;

    public function test_license_with_installation_cannot_be_hard_deleted(): void
    {
        $customer = Customer::query()->create([
            'customer_code' => 'CUS-RETENTION',
            'name' => 'Retention Test',
            'status' => Customer::STATUS_ACTIVE,
        ]);
        $product = Product::query()->create([
            'code' => 'decor-office-retention',
            'name_ar' => 'Retention',
            'name_en' => 'Retention',
            'is_active' => true,
        ]);
        $plan = Plan::query()->create([
            'product_id' => $product->id,
            'code' => 'retention',
            'name_ar' => 'Retention',
            'name_en' => 'Retention',
            'default_max_users' => 1,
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
            'max_users' => 1,
            'starts_at' => now(),
            'expires_at' => now()->addYear(),
        ]);
        LicenseInstallation::query()->create([
            'license_id' => $license->id,
            'installation_id' => (string) Str::uuid(),
            'status' => LicenseInstallation::STATUS_ACTIVE,
        ]);

        try {
            $license->delete();
            $this->fail('License authority history was deleted.');
        } catch (QueryException) {
            $this->assertDatabaseCount('licenses', 1);
            $this->assertDatabaseCount('license_installations', 1);
        }
    }
}
