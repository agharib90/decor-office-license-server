<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\License;
use App\Models\LicenseInstallation;
use App\Models\Plan;
use App\Models\Product;
use App\Services\Licensing\CommercialLicenseStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommercialLicenseStatusPrecedenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_terminal_installation_and_expiry_precede_suspension(): void
    {
        $customer = Customer::query()->create(['customer_code' => 'CUS-STATE', 'name' => 'State Customer', 'status' => Customer::STATUS_SUSPENDED]);
        $product = Product::query()->create(['code' => 'state-product', 'name_ar' => 'State', 'name_en' => 'State', 'is_active' => true]);
        $plan = Plan::query()->create([
            'product_id' => $product->id, 'code' => 'state-plan',
            'name_ar' => 'State', 'name_en' => 'State',
            'default_max_users' => 10, 'is_custom' => false, 'is_active' => true,
        ]);
        $license = License::query()->create([
            'license_id' => '60000000-0000-4000-8000-000000000099',
            'customer_id' => $customer->id, 'product_id' => $product->id,
            'plan_id' => $plan->id,
            'license_model' => License::MODEL_SUBSCRIPTION,
            'status' => License::STATUS_SUSPENDED, 'starts_at' => now()->subYear(),
            'expires_at' => now()->subDay(),
        ]);
        $installation = $license->installations()->create([
            'installation_id' => '20000000-0000-4000-8000-000000000099',
            'status' => LicenseInstallation::STATUS_TRANSFERRED,
        ]);

        $this->assertSame(
            License::STATUS_REVOKED,
            app(CommercialLicenseStatusService::class)->leaseStatus($license, $installation),
        );

        $installation->update(['status' => LicenseInstallation::STATUS_ACTIVE]);
        $license->update(['expires_at' => now()->addYear()]);
        $this->assertSame(
            License::STATUS_SUSPENDED,
            app(CommercialLicenseStatusService::class)->leaseStatus($license->fresh(['customer', 'product']), $installation->fresh()),
        );
    }
}
