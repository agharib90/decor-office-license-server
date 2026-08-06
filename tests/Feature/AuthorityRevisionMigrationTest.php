<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\License;
use App\Models\LicenseInstallation;
use App\Models\Plan;
use App\Models\Product;
use App\Services\Licensing\LicenseAuthorityRevisionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuthorityRevisionMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_backfill_counts_existing_online_and_offline_authorities(): void
    {
        $migration = require database_path(
            'migrations/2026_08_06_120000_add_authority_revision_to_license_installations.php',
        );
        $migration->down();

        $product = Product::query()->create([
            'code' => 'decor-office-authority-upgrade',
            'name_ar' => 'Decor Office Authority Upgrade',
            'name_en' => 'Decor Office Authority Upgrade',
            'is_active' => true,
        ]);
        $plan = Plan::query()->create([
            'product_id' => $product->id,
            'code' => 'authority-upgrade-plan',
            'name_ar' => 'Authority Upgrade',
            'name_en' => 'Authority Upgrade',
            'is_custom' => false,
            'is_active' => true,
        ]);
        $customer = Customer::query()->create([
            'customer_code' => 'CUS-AUTHORITY-UPGRADE',
            'name' => 'Authority Upgrade Customer',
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
            'max_installations' => 2,
            'starts_at' => now()->subMonth(),
            'expires_at' => now()->addMonths(11),
        ]);

        $withHistory = LicenseInstallation::query()->create([
            'license_id' => $license->id,
            'installation_id' => (string) Str::uuid(),
            'status' => LicenseInstallation::STATUS_ACTIVE,
            'activated_at' => now()->subMonth(),
        ]);
        $withoutHistory = LicenseInstallation::query()->create([
            'license_id' => $license->id,
            'installation_id' => (string) Str::uuid(),
            'status' => LicenseInstallation::STATUS_ACTIVE,
            'activated_at' => now()->subMonth(),
        ]);

        foreach ([1, 2] as $sequence) {
            DB::table('license_leases')->insert([
                'lease_id' => (string) Str::uuid(),
                'license_id' => $license->id,
                'license_installation_id' => $withHistory->id,
                'sequence' => $sequence,
                'epoch' => 1,
                'status' => License::STATUS_ACTIVE,
                'request_id' => (string) Str::uuid(),
                'request_hash' => hash('sha256', 'lease-'.$sequence),
                'issued_at' => now(),
                'valid_from' => now(),
                'valid_until' => now()->addDay(),
                'next_check_at' => now()->addHour(),
                'revoked_at' => null,
                'is_current' => $sequence === 2,
                'response_envelope' => json_encode(
                    ['sequence' => $sequence],
                    JSON_THROW_ON_ERROR,
                ),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $artifactContents = json_encode(
            ['artifact_revision' => 3],
            JSON_THROW_ON_ERROR,
        );
        $artifactHash = hash('sha256', $artifactContents);
        $snapshot = json_encode(
            ['license_id' => $license->license_id],
            JSON_THROW_ON_ERROR,
        );

        DB::table('offline_license_issuances')->insert([
            'issuance_uuid' => (string) Str::uuid(),
            'license_id' => $license->id,
            'license_installation_id' => $withHistory->id,
            'offline_activation_request_id' => null,
            'revision' => 3,
            'is_current' => true,
            'status' => 'current',
            'filename' => 'authority-upgrade.dolic',
            'artifact_path' => 'database://authority-upgrade',
            'artifact_contents' => $artifactContents,
            'artifact_sha256' => $artifactHash,
            'payload_sha256' => $artifactHash,
            'snapshot_sha256' => hash('sha256', $snapshot),
            'license_snapshot_json' => $snapshot,
            'hardware_identity_snapshot_json' => null,
            'signing_key_id' => 'authority-upgrade-key',
            'issued_by' => null,
            'issued_at' => now(),
            'issue_reason' => 'migration_backfill_test',
            'supersedes_id' => null,
            'idempotency_key' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertFalse(
            Schema::hasColumn('license_installations', 'authority_revision'),
        );

        $migration->up();

        $this->assertTrue(
            Schema::hasColumn('license_installations', 'authority_revision'),
        );
        $this->assertDatabaseHas('license_installations', [
            'id' => $withoutHistory->id,
            'authority_revision' => 0,
        ]);
        $this->assertDatabaseHas('license_installations', [
            'id' => $withHistory->id,
            'authority_revision' => 3,
        ]);

        $nextRevision = app(LicenseAuthorityRevisionService::class)
            ->next($withHistory->fresh());

        $this->assertSame(4, $nextRevision);
        $this->assertDatabaseHas('license_installations', [
            'id' => $withHistory->id,
            'authority_revision' => 4,
        ]);
    }
}