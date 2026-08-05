<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\License;
use App\Models\LicenseInstallation;
use App\Models\OfflineActivationRequest;
use App\Models\Plan;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class OfflineLicenseIssuanceMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_upgrade_backfill_preserves_legacy_bytes_and_hash(): void
    {
        $migration = require database_path(
            'migrations/2026_08_06_100000_create_offline_license_issuances.php',
        );
        $migration->down();

        $product = Product::query()->create([
            'code' => 'decor-office-upgrade',
            'name_ar' => 'Decor Office Upgrade',
            'name_en' => 'Decor Office Upgrade',
            'is_active' => true,
        ]);
        $plan = Plan::query()->create([
            'product_id' => $product->id,
            'code' => 'upgrade-plan',
            'name_ar' => 'Upgrade',
            'name_en' => 'Upgrade',
            'is_custom' => false,
            'is_active' => true,
        ]);
        $customer = Customer::query()->create([
            'customer_code' => 'CUS-UPGRADE',
            'name' => 'Upgrade Customer',
            'status' => Customer::STATUS_ACTIVE,
        ]);
        $license = License::query()->create([
            'license_id' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'plan_id' => $plan->id,
            'license_model' => License::MODEL_SUBSCRIPTION,
            'deployment_mode' => License::DEPLOYMENT_LOCAL_HARDWARE,
            'status' => License::STATUS_ACTIVE,
            'max_users' => 5,
            'starts_at' => now()->subMonth(),
            'expires_at' => now()->addMonths(11),
        ]);
        $installation = LicenseInstallation::query()->create([
            'license_id' => $license->id,
            'installation_id' => (string) Str::uuid(),
            'status' => LicenseInstallation::STATUS_ACTIVE,
            'activated_at' => now()->subMonth(),
        ]);
        $contents = "{\n  \"legacy\": true,\n  \"opaque\": \"same bytes\"\n}";
        $hash = hash('sha256', $contents);
        $request = OfflineActivationRequest::query()->create([
            'request_id' => (string) Str::uuid(),
            'installation_id' => $installation->installation_id,
            'product_id' => $product->id,
            'status' => OfflineActivationRequest::STATUS_ISSUED,
            'deployment_mode' => License::DEPLOYMENT_LOCAL_HARDWARE,
            'device_fingerprint' => hash('sha256', 'upgrade-device'),
            'device_public_key' => base64_encode(str_repeat('k', 32)),
            'file_sha256' => hash('sha256', 'upgrade-request'),
            'generated_at' => now()->subMonth(),
            'imported_at' => now()->subMonth(),
            'payload' => ['schema_version' => 1],
            'license_id' => $license->id,
            'license_installation_id' => $installation->id,
            'issued_at' => now()->subMonth(),
            'license_filename' => 'legacy.dolic',
            'license_file_sha256' => $hash,
            'issued_file_contents' => $contents,
        ]);

        $migration->up();

        $this->assertDatabaseHas('offline_license_issuances', [
            'license_id' => $license->id,
            'license_installation_id' => $installation->id,
            'offline_activation_request_id' => $request->id,
            'revision' => 1,
            'is_current' => true,
            'artifact_sha256' => $hash,
            'artifact_path' => 'legacy-db://offline_activation_requests/'.$request->id,
        ]);
        $row = DB::table(
            'offline_license_issuances',
        )->firstOrFail();
        $this->assertSame($contents, $row->artifact_contents);
        $this->assertSame($hash, hash('sha256', $row->artifact_contents));
    }
}
