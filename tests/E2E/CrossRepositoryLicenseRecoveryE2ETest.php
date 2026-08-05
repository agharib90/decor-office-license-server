<?php

namespace Tests\E2E;

use App\Models\Customer;
use App\Models\License;
use App\Models\LicenseEvent;
use App\Models\LicenseInstallation;
use App\Models\Module;
use App\Models\OfflineActivationRequest;
use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use App\Services\Licensing\OfflineActivationCipher;
use App\Services\Licensing\OfflineLicenseIssuanceService;
use App\Services\Licensing\SameDeviceRebindService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CrossRepositoryLicenseRecoveryE2ETest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'CROSS_REPO_REQUEST_A',
            'CROSS_REPO_REQUEST_B',
            'CROSS_REPO_REQUEST_C',
            'CROSS_REPO_ARTIFACT_B1',
            'CROSS_REPO_ARTIFACT_B2',
            'CROSS_REPO_SERVER_PROOF',
        ] as $name) {
            if (! is_string(env($name)) || trim((string) env($name)) === '') {
                $this->markTestSkipped("Missing isolated E2E input [{$name}].");
            }
        }

        Storage::fake('local', [
            'root' => (string) env(
                'CROSS_REPO_SERVER_STORAGE',
                storage_path('framework/testing/e2e-artifacts'),
            ),
        ]);
    }

    public function test_real_client_requests_complete_recovery_renewal_and_transfer_routing(): void
    {
        $cipher = app(OfflineActivationCipher::class);
        $issuances = app(OfflineLicenseIssuanceService::class);
        $rebinds = app(SameDeviceRebindService::class);
        $admin = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
            'is_active' => true,
        ]);
        [$license, $product] = $this->license();
        $originalExpiry = $license->expires_at->copy();
        $maxInstallations = $license->max_installations;

        $requestA = $this->importRequest(
            (string) env('CROSS_REPO_REQUEST_A'),
            $product,
            $cipher,
        );
        $installationA = $this->createInstallation(
            $license,
            $requestA,
            $cipher,
        );
        $issuedA = $issuances->issue(
            $license,
            $installationA,
            $requestA,
            $admin,
            'initial_e2e_activation',
            (string) Str::uuid(),
        )['issuance'];
        $downloadOne = $issuances->contents($issuedA);
        $downloadTwo = $issuances->contents($issuedA);

        $this->assertSame($downloadOne, $downloadTwo);
        $this->assertSame(
            $issuedA->artifact_sha256,
            hash('sha256', $downloadOne),
        );

        $requestB = $this->importRequest(
            (string) env('CROSS_REPO_REQUEST_B'),
            $product,
            $cipher,
        );
        $sameDevice = $rebinds->approve(
            $requestB,
            $license,
            $admin,
            'same physical host after isolated reinstall',
            (string) Str::uuid(),
        );

        $this->assertTrue($sameDevice['approved']);
        $installationB = $sameDevice['installation'];
        $artifactB1 = $sameDevice['issuance'];
        file_put_contents(
            (string) env('CROSS_REPO_ARTIFACT_B1'),
            $issuances->contents($artifactB1),
        );

        $license->refresh();
        $installationA->refresh();
        $expiryAfterRebind = $license->expires_at->copy();
        $this->assertTrue($originalExpiry->equalTo($expiryAfterRebind));
        $this->assertSame($maxInstallations, $license->max_installations);
        $this->assertSame(
            LicenseInstallation::STATUS_REVOKED,
            $installationA->status,
        );
        $this->assertSame(
            1,
            LicenseInstallation::query()
                ->where('license_id', $license->id)
                ->where('status', LicenseInstallation::STATUS_ACTIVE)
                ->count(),
        );

        $requestC = $this->importRequest(
            (string) env('CROSS_REPO_REQUEST_C'),
            $product,
            $cipher,
        );
        $differentDevice = $rebinds->approve(
            $requestC,
            $license,
            $admin,
            'different physical host must use transfer',
            (string) Str::uuid(),
        );

        $this->assertFalse($differentDevice['approved']);
        $this->assertSame('different_device', $differentDevice['decision']);
        $this->assertSame('requires_transfer', $requestC->fresh()->rebind_status);
        $this->assertDatabaseCount('license_installations', 2);

        $renewedExpiry = $originalExpiry->copy()->addYear();
        $license->update(['expires_at' => $renewedExpiry]);
        $artifactB2 = $issuances->issue(
            $license->fresh(),
            $installationB,
            $requestB,
            $admin,
            'explicit_e2e_subscription_renewal',
            (string) Str::uuid(),
        )['issuance'];
        file_put_contents(
            (string) env('CROSS_REPO_ARTIFACT_B2'),
            $issuances->contents($artifactB2),
        );

        $this->assertSame(2, $artifactB2->revision);
        $this->assertTrue(
            $renewedExpiry->equalTo($license->fresh()->expires_at),
        );
        $this->assertNotSame(
            $artifactB1->artifact_sha256,
            $artifactB2->artifact_sha256,
        );

        $events = LicenseEvent::query()->orderBy('id')->get();

        foreach ($events as $index => $event) {
            $this->assertNotEmpty($event->event_hash);

            if ($index > 0) {
                $this->assertSame(
                    $events[$index - 1]->event_hash,
                    $event->previous_hash,
                );
            }
        }

        $sentinel = trim((string) env('CROSS_REPO_RAW_SENTINEL', 'RAW-E2E-SERIAL'));
        $databaseEvidence = json_encode([
            'requests' => OfflineActivationRequest::query()->get()->toArray(),
            'events' => $events->toArray(),
        ], JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($sentinel, $databaseEvidence);

        $proof = [
            'download_sha256_first' => hash('sha256', $downloadOne),
            'download_sha256_second' => hash('sha256', $downloadTwo),
            'same_bytes' => hash_equals($downloadOne, $downloadTwo),
            'original_expiry' => $originalExpiry->toIso8601String(),
            'expiry_after_rebind' => $expiryAfterRebind->toIso8601String(),
            'renewed_expiry' => $renewedExpiry->toIso8601String(),
            'max_installations' => $license->max_installations,
            'active_installations' => LicenseInstallation::query()
                ->where('status', LicenseInstallation::STATUS_ACTIVE)
                ->count(),
            'installation_a_status' => $installationA->status,
            'installation_b_status' => $installationB->fresh()->status,
            'installation_c_decision' => $differentDevice['decision'],
            'artifact_b_revision_1_sha256' => $artifactB1->artifact_sha256,
            'artifact_b_revision_2_sha256' => $artifactB2->artifact_sha256,
            'audit_events' => $events->count(),
            'audit_chain_valid' => true,
            'raw_hardware_present' => str_contains($databaseEvidence, $sentinel),
        ];
        file_put_contents(
            (string) env('CROSS_REPO_SERVER_PROOF'),
            json_encode(
                $proof,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
            ).PHP_EOL,
        );
    }

    private function importRequest(
        string $path,
        Product $product,
        OfflineActivationCipher $cipher,
    ): OfflineActivationRequest {
        $contents = file_get_contents($path);
        $this->assertIsString($contents);
        $payload = $cipher->decryptActivationRequest($contents);

        return OfflineActivationRequest::query()->create([
            'request_id' => $payload['request_id'],
            'installation_id' => $payload['installation_id'],
            'product_id' => $product->id,
            'status' => OfflineActivationRequest::STATUS_PENDING,
            'deployment_mode' => $payload['deployment_mode'],
            'machine_name' => $payload['machine_name'] ?? null,
            'application_version' => $payload['application_version'] ?? null,
            'device_fingerprint' => $payload['device_fingerprint'],
            'device_public_key' => $payload['device_public_key'],
            'file_sha256' => hash('sha256', $contents),
            'generated_at' => $payload['generated_at'],
            'imported_at' => now(),
            'payload' => $payload,
        ]);
    }

    private function createInstallation(
        License $license,
        OfflineActivationRequest $request,
        OfflineActivationCipher $cipher,
    ): LicenseInstallation {
        return $license->installations()->create([
            'installation_id' => $request->installation_id,
            'status' => LicenseInstallation::STATUS_ACTIVE,
            'machine_name' => $request->machine_name,
            'application_version' => $request->application_version,
            'activated_at' => now(),
            'first_seen_at' => now(),
            'metadata' => [
                'offline_activation' => true,
                'device_fingerprint' => $request->device_fingerprint,
                'device_key_id' => $cipher->recipientKeyIdFromBase64(
                    $request->device_public_key,
                ),
            ],
        ]);
    }

    private function license(): array
    {
        $product = Product::query()->create([
            'code' => 'decor-office',
            'name_ar' => 'Decor Office',
            'name_en' => 'Decor Office',
            'is_active' => true,
        ]);
        $plan = Plan::query()->create([
            'product_id' => $product->id,
            'code' => 'professional',
            'name_ar' => 'Professional',
            'name_en' => 'Professional',
            'default_max_users' => 10,
            'is_custom' => false,
            'is_active' => true,
        ]);
        $module = Module::query()->create([
            'product_id' => $product->id,
            'code' => 'projects',
            'name_ar' => 'Projects',
            'name_en' => 'Projects',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $customer = Customer::query()->create([
            'customer_code' => 'E2E-CUSTOMER',
            'name' => 'E2E Customer',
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
            'max_users' => 10,
            'max_installations' => 1,
            'starts_at' => now()->subMonths(6),
            'expires_at' => now()->addMonths(6),
        ]);
        $license->modules()->sync([$module->id]);

        return [$license, $product];
    }
}
