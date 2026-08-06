<?php

namespace Tests\Feature;

use App\Exceptions\CommercialLicenseException;
use App\Models\Customer;
use App\Models\License;
use App\Models\LicenseDeviceCredential;
use App\Models\LicenseInstallation;
use App\Models\Module;
use App\Models\Plan;
use App\Models\Product;
use App\Services\Licensing\CanonicalJson;
use App\Services\Licensing\CommercialLicenseLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\TestCase;

class CommercialLicenseLifecycleServiceTest extends TestCase
{
    use RefreshDatabase;

    private string $signingDirectory;

    private string $privateKeyPath;

    private string $publicKeyPath;

    private License $license;

    private string $installationId;

    private string $deviceKeyPair;

    protected function setUp(): void
    {
        parent::setUp();

        $this->signingDirectory = storage_path(
            'framework/testing/v2-lifecycle-signing-'.Str::uuid(),
        );
        $this->privateKeyPath = $this->signingDirectory.'/private.key';
        $this->publicKeyPath = $this->signingDirectory.'/public.key';
        mkdir($this->signingDirectory, 0700, true);
        $signingPair = sodium_crypto_sign_keypair();
        file_put_contents(
            $this->privateKeyPath,
            base64_encode(sodium_crypto_sign_secretkey($signingPair)),
        );
        file_put_contents(
            $this->publicKeyPath,
            base64_encode(sodium_crypto_sign_publickey($signingPair)),
        );
        config([
            'license.signing.private_key_path' => $this->privateKeyPath,
            'license.signing.public_key_path' => $this->publicKeyPath,
            'license.v2.device_timestamp_skew_seconds' => 300,
            'license.v2.lease_days' => 14,
            'license.v2.next_check_hours' => 24,
        ]);

        $this->license = $this->createLicense();
        $this->installationId = (string) Str::uuid();
        $this->deviceKeyPair = sodium_crypto_box_keypair();
    }

    protected function tearDown(): void
    {
        @unlink($this->privateKeyPath);
        @unlink($this->publicKeyPath);
        @rmdir($this->signingDirectory);

        parent::tearDown();
    }

    public function test_activation_persists_credential_and_first_lease(): void
    {
        $activation = $this->activate();

        $this->assertFalse($activation['replayed']);
        $this->assertSame(1, $activation['body']['lease']['payload']['sequence']);
        $this->assertSame(1, $activation['body']['lease']['payload']['epoch']);
        $this->assertSame(
            1,
            $activation['body']['license_document']['payload']['artifact_revision'],
        );
        $this->assertDatabaseHas('license_installations', [
            'installation_id' => $this->installationId,
            'lease_epoch' => 1,
            'last_lease_sequence' => 1,
            'authority_revision' => 1,
        ]);
        $credential = LicenseDeviceCredential::query()->sole();
        $this->assertSame(64, strlen($credential->credential_hash));
        $this->assertStringNotContainsString(
            $this->openCredential($activation['body']['device_credential'])['credential'],
            $credential->credential_ciphertext,
        );
        $this->assertDatabaseCount('license_leases', 1);
        $this->assertDatabaseCount('license_idempotency_requests', 1);
    }

    public function test_exact_activation_replay_returns_stored_response_once(): void
    {
        $requestId = (string) Str::uuid();
        [$request, $data] = $this->activationRequest($requestId);
        $first = app(CommercialLicenseLifecycleService::class)
            ->activate($request, $data);
        $second = app(CommercialLicenseLifecycleService::class)
            ->activate($request, $data);

        $this->assertTrue($second['replayed']);
        $this->assertSame(
            app(CanonicalJson::class)->encode($first['body']),
            app(CanonicalJson::class)->encode($second['body']),
        );
        $this->assertDatabaseCount('license_installations', 1);
        $this->assertDatabaseCount('license_device_credentials', 1);
        $this->assertDatabaseCount('license_leases', 1);
    }

    public function test_reused_request_id_with_different_body_is_rejected(): void
    {
        $requestId = (string) Str::uuid();
        [$request, $data] = $this->activationRequest($requestId);
        app(CommercialLicenseLifecycleService::class)
            ->activate($request, $data);

        [$changedRequest, $changedData] = $this->activationRequest(
            $requestId,
            ['machine_name' => 'DIFFERENT-MACHINE'],
        );

        $this->assertCommercialError(
            'IDEMPOTENCY_CONFLICT',
            fn () => app(CommercialLicenseLifecycleService::class)
                ->activate($changedRequest, $changedData),
        );
    }

    public function test_installation_capacity_blocks_a_second_device(): void
    {
        $this->activate();
        $this->installationId = (string) Str::uuid();
        $this->deviceKeyPair = sodium_crypto_box_keypair();

        $this->assertCommercialError(
            'INSTALLATION_CAPACITY_EXCEEDED',
            fn () => $this->activate(),
        );
    }

    public function test_heartbeat_increments_once_and_competing_checkpoint_is_stale(): void
    {
        $activation = $this->activate();
        $credential = $this->openCredential(
            $activation['body']['device_credential'],
        );
        [$request, $data] = $this->heartbeatRequest(
            $activation['body']['lease'],
            $credential,
        );
        $renewed = app(CommercialLicenseLifecycleService::class)
            ->heartbeat($request, $data);

        $this->assertSame(2, $renewed['body']['lease']['payload']['sequence']);
        $this->assertSame(
            2,
            $renewed['body']['license_document']['payload']['artifact_revision'],
        );
        $this->assertDatabaseCount('license_leases', 2);
        $this->assertSame(
            2,
            LicenseInstallation::query()->sole()->authority_revision,
        );

        [$competing, $competingData] = $this->heartbeatRequest(
            $activation['body']['lease'],
            $credential,
        );
        $this->assertCommercialError(
            'LEASE_SEQUENCE_STALE',
            fn () => app(CommercialLicenseLifecycleService::class)
                ->heartbeat($competing, $competingData),
        );
    }

    public function test_exact_heartbeat_replay_does_not_increment_sequence(): void
    {
        $activation = $this->activate();
        $credential = $this->openCredential(
            $activation['body']['device_credential'],
        );
        [$request, $data] = $this->heartbeatRequest(
            $activation['body']['lease'],
            $credential,
        );
        $first = app(CommercialLicenseLifecycleService::class)
            ->heartbeat($request, $data);
        $second = app(CommercialLicenseLifecycleService::class)
            ->heartbeat($request, $data);

        $this->assertTrue($second['replayed']);
        $this->assertSame(
            app(CanonicalJson::class)->encode($first['body']),
            app(CanonicalJson::class)->encode($second['body']),
        );
        $this->assertSame(
            2,
            LicenseInstallation::query()->sole()->last_lease_sequence,
        );
        $this->assertSame(
            2,
            LicenseInstallation::query()->sole()->authority_revision,
        );
        $this->assertDatabaseCount('license_leases', 2);
    }

    public function test_forged_expired_and_revoked_credentials_are_rejected(): void
    {
        $activation = $this->activate();
        $credentialData = $this->openCredential(
            $activation['body']['device_credential'],
        );
        [$forged, $forgedData] = $this->heartbeatRequest(
            $activation['body']['lease'],
            $credentialData,
            signatureOverride: base64_encode(str_repeat('x', 32)),
        );
        try {
            $this->assertCommercialError(
                'DEVICE_SIGNATURE_INVALID',
                fn () => app(CommercialLicenseLifecycleService::class)
                    ->heartbeat($forged, $forgedData),
            );
        } finally {
            $credential = LicenseDeviceCredential::query()->sole();
            $credential->forceFill([
                'expires_at' => now()->subMinute(),
            ])->save();
        }

        [$expired, $expiredData] = $this->heartbeatRequest(
            $activation['body']['lease'],
            $credentialData,
        );

        try {
            app(CommercialLicenseLifecycleService::class)
                ->heartbeat($expired, $expiredData);
            $this->fail('Expected an expired credential error.');
        } catch (CommercialLicenseException $exception) {
            $this->assertSame(
                'DEVICE_CREDENTIAL_EXPIRED',
                $exception->errorCode,
            );
        }

        $credential->forceFill([
            'expires_at' => null,
            'credential_status' => LicenseDeviceCredential::STATUS_REVOKED,
            'revoked_at' => now(),
        ])->save();
        [$revoked, $revokedData] = $this->heartbeatRequest(
            $activation['body']['lease'],
            $credentialData,
        );
        $this->assertCommercialError(
            'DEVICE_CREDENTIAL_REVOKED',
            fn () => app(CommercialLicenseLifecycleService::class)
                ->heartbeat($revoked, $revokedData),
        );
    }

    public function test_request_outside_clock_skew_is_rejected(): void
    {
        $activation = $this->activate();
        $credential = $this->openCredential(
            $activation['body']['device_credential'],
        );
        [$request, $data] = $this->heartbeatRequest(
            $activation['body']['lease'],
            $credential,
            clientTime: now()->subMinutes(10)->toIso8601String(),
        );

        $this->assertCommercialError(
            'DEVICE_CLOCK_SKEW',
            fn () => app(CommercialLicenseLifecycleService::class)
                ->heartbeat($request, $data),
        );
    }

    public function test_preflight_reports_existing_capacity_violation_read_only(): void
    {
        $this->license->installations()->createMany([
            [
                'installation_id' => (string) Str::uuid(),
                'status' => LicenseInstallation::STATUS_ACTIVE,
            ],
            [
                'installation_id' => (string) Str::uuid(),
                'status' => LicenseInstallation::STATUS_ACTIVE,
            ],
        ]);

        $this->artisan('license:preflight-installation-capacity')
            ->expectsOutputToContain(
                'Installation-capacity violations must be resolved',
            )
            ->assertFailed();
        $this->assertDatabaseCount('license_installations', 2);
    }

    private function activate(): array
    {
        [$request, $data] = $this->activationRequest((string) Str::uuid());

        return app(CommercialLicenseLifecycleService::class)
            ->activate($request, $data);
    }

    /** @return array{0:Request,1:array<string,mixed>} */
    private function activationRequest(
        string $requestId,
        array $overrides = [],
    ): array {
        $publicKey = sodium_crypto_box_publickey($this->deviceKeyPair);
        $data = array_merge([
            'schema_version' => 2,
            'request_id' => $requestId,
            'installation_id' => $this->installationId,
            'license_id' => $this->license->license_id,
            'product_code' => 'decor-office',
            'device_public_key' => base64_encode($publicKey),
            'device_key_id' => 'installation:'.substr(
                hash('sha256', $publicKey),
                0,
                24,
            ),
            'device_fingerprint' => hash(
                'sha256',
                'fixture|'.$this->installationId,
            ),
            'client_time' => now()->utc()->toIso8601String(),
            'machine_name' => 'OFFICE-SERVER-01',
            'application_version' => '2.0.0',
        ], $overrides);

        return [$this->request('/api/v2/activate', $data), $data];
    }

    /** @return array{0:Request,1:array<string,mixed>} */
    private function heartbeatRequest(
        array $lease,
        array $credential,
        ?string $clientTime = null,
        ?string $signatureOverride = null,
    ): array {
        $clientTime ??= now()->utc()->toIso8601String();
        $data = [
            'schema_version' => 2,
            'request_id' => (string) Str::uuid(),
            'installation_id' => $this->installationId,
            'license_id' => $this->license->license_id,
            'current_lease_id' => $lease['payload']['lease_id'],
            'current_lease_sequence' => $lease['payload']['sequence'],
            'current_lease_epoch' => $lease['payload']['epoch'],
            'client_time' => $clientTime,
            'application_version' => '2.0.0',
            'machine_name' => 'OFFICE-SERVER-01',
        ];
        $body = app(CanonicalJson::class)->encode($data);
        $canonical = implode("\n", [
            'POST',
            '/api/v2/heartbeat',
            $data['request_id'],
            $data['installation_id'],
            $data['client_time'],
            hash('sha256', $body),
        ]);
        $secret = base64_decode($credential['credential'], true);
        $signature = $signatureOverride ?? base64_encode(hash_hmac(
            'sha256',
            $canonical,
            $secret,
            true,
        ));

        return [
            $this->request('/api/v2/heartbeat', $data, [
                'HTTP_X_LICENSE_REQUEST_ID' => $data['request_id'],
                'HTTP_X_INSTALLATION_ID' => $data['installation_id'],
                'HTTP_X_DEVICE_TIMESTAMP' => $data['client_time'],
                'HTTP_X_DEVICE_CREDENTIAL_ID' => $credential['credential_id'],
                'HTTP_X_DEVICE_SIGNATURE' => $signature,
            ]),
            $data,
        ];
    }

    private function request(
        string $path,
        array $data,
        array $server = [],
    ): Request {
        return Request::create(
            $path,
            'POST',
            [],
            [],
            [],
            array_merge([
                'CONTENT_TYPE' => 'application/json',
                'REMOTE_ADDR' => '127.0.0.1',
            ], $server),
            app(CanonicalJson::class)->encode($data),
        );
    }

    private function openCredential(array $delivery): array
    {
        $opened = sodium_crypto_box_seal_open(
            base64_decode($delivery['ciphertext'], true),
            $this->deviceKeyPair,
        );

        $this->assertNotFalse($opened);

        return json_decode($opened, true, flags: JSON_THROW_ON_ERROR);
    }

    private function assertCommercialError(
        string $code,
        callable $callback,
    ): void {
        try {
            $callback();
            $this->fail("Expected commercial error {$code}.");
        } catch (CommercialLicenseException $exception) {
            $this->assertSame($code, $exception->errorCode);
        }
    }

    private function createLicense(): License
    {
        $customer = Customer::query()->create([
            'customer_code' => 'CUS-V2-001',
            'name' => 'Commercial V2 Customer',
            'status' => Customer::STATUS_ACTIVE,
        ]);
        $product = Product::query()->create([
            'code' => 'decor-office',
            'name_ar' => 'Decor Office',
            'name_en' => 'Decor Office',
            'is_active' => true,
        ]);
        $plan = Plan::query()->create([
            'product_id' => $product->id,
            'code' => 'business',
            'name_ar' => 'Business',
            'name_en' => 'Business',
            'default_max_users' => 10,
            'is_custom' => false,
            'is_active' => true,
        ]);
        $module = Module::query()->create([
            'product_id' => $product->id,
            'code' => 'projects',
            'name_ar' => 'Projects',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $plan->modules()->sync([$module->id]);
        $license = License::query()->create([
            'license_id' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'plan_id' => $plan->id,
            'license_model' => License::MODEL_SUBSCRIPTION,
            'status' => License::STATUS_ACTIVE,
            'max_users' => 10,
            'max_installations' => 1,
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addYear(),
        ]);
        $license->modules()->sync([$module->id]);

        return $license->fresh([
            'customer',
            'product',
            'plan',
            'modules',
        ]);
    }
}
