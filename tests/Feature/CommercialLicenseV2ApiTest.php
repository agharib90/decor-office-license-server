<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\License;
use App\Models\LicenseInstallation;
use App\Models\Module;
use App\Models\Plan;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CommercialLicenseV2ApiTest extends TestCase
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
            'framework/testing/v2-api-signing-'.Str::uuid(),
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

    public function test_v2_validation_error_has_stable_contract(): void
    {
        $this->postJson(route('api.v2.activate'), [])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonPath('error.retryable', false)
            ->assertJsonStructure([
                'request_id',
                'error' => ['code', 'message', 'fields', 'retryable'],
            ]);
    }

    public function test_real_v2_http_lifecycle_delivers_status_and_idempotency(): void
    {
        $activationData = $this->activationData();
        $activation = $this->postJson(
            route('api.v2.activate'),
            $activationData,
        )
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('lease.payload.sequence', 1)
            ->assertJsonPath('lease.payload.epoch', 1)
            ->assertJsonPath('license_document.payload.status', 'active')
            ->assertJsonStructure([
                'device_credential' => [
                    'algorithm',
                    'recipient_key_id',
                    'ciphertext',
                ],
                'license_document',
                'lease',
            ])
            ->json();
        $this->assertSame(
            1,
            $activation['license_document']['payload']['artifact_revision'],
        );

        $replayedActivation = $this->postJson(
            route('api.v2.activate'),
            $activationData,
        )
            ->assertOk()
            ->assertHeader('X-Idempotent-Replay', 'true')
            ->json();
        $this->assertSame(
            $activation['lease']['payload']['lease_id'],
            $replayedActivation['lease']['payload']['lease_id'],
        );
        $credential = $this->openCredential(
            $activation['device_credential'],
        );

        $active = $this->authenticatedPost(
            route('api.v2.heartbeat'),
            $this->heartbeatData($activation['lease']),
            $credential,
        )
            ->assertOk()
            ->assertJsonPath('lease.payload.sequence', 2)
            ->assertJsonPath('lease.payload.status', 'active')
            ->json();

        $this->assertSame(
            2,
            $active['license_document']['payload']['artifact_revision'],
        );

        $this->license->update(['status' => License::STATUS_SUSPENDED]);
        $suspended = $this->authenticatedPost(
            route('api.v2.heartbeat'),
            $this->heartbeatData($active['lease']),
            $credential,
        )
            ->assertOk()
            ->assertJsonPath('lease.payload.sequence', 3)
            ->assertJsonPath('lease.payload.status', 'suspended')
            ->assertJsonPath(
                'license_document.payload.status',
                'suspended',
            )
            ->json();

        $this->assertSame(
            3,
            $suspended['license_document']['payload']['artifact_revision'],
        );

        $this->license->update(['status' => License::STATUS_ACTIVE]);
        $reactivated = $this->authenticatedPost(
            route('api.v2.heartbeat'),
            $this->heartbeatData($suspended['lease']),
            $credential,
        )
            ->assertOk()
            ->assertJsonPath('lease.payload.sequence', 4)
            ->assertJsonPath('lease.payload.status', 'active')
            ->assertJsonPath('license_document.payload.status', 'active')
            ->json();

        $this->assertSame(
            4,
            $reactivated['license_document']['payload']['artifact_revision'],
        );
        $this->assertSame(
            4,
            LicenseInstallation::query()->sole()->authority_revision,
        );

        $deactivationData = [
            'schema_version' => 2,
            'request_id' => (string) Str::uuid(),
            'installation_id' => $this->installationId,
            'license_id' => $this->license->license_id,
            'current_lease_id' => $reactivated['lease']['payload']['lease_id'],
            'current_lease_sequence' => $reactivated['lease']['payload']['sequence'],
            'current_lease_epoch' => $reactivated['lease']['payload']['epoch'],
            'client_time' => now()->utc()->toIso8601String(),
            'reason' => 'test-deactivation',
        ];
        $deactivated = $this->authenticatedPost(
            route('api.v2.deactivate'),
            $deactivationData,
            $credential,
        )
            ->assertOk()
            ->assertJsonPath('status', 'disabled')
            ->assertJsonPath('deactivated', true)
            ->json();
        $replayedDeactivation = $this->authenticatedPost(
            route('api.v2.deactivate'),
            $deactivationData,
            $credential,
        )
            ->assertOk()
            ->assertHeader('X-Idempotent-Replay', 'true')
            ->json();

        $this->assertEquals($deactivated, $replayedDeactivation);
        $this->assertSame(
            LicenseInstallation::STATUS_DISABLED,
            LicenseInstallation::query()->sole()->status,
        );
        $this->assertDatabaseHas('license_installations', [
            'installation_id' => $this->installationId,
            'lease_epoch' => 2,
            'last_lease_sequence' => 0,
        ]);
    }

    private function activationData(): array
    {
        $publicKey = sodium_crypto_box_publickey($this->deviceKeyPair);

        return [
            'schema_version' => 2,
            'request_id' => (string) Str::uuid(),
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
            'application_version' => '2.0.0',
            'machine_name' => 'OFFICE-SERVER-01',
        ];
    }

    private function heartbeatData(array $lease): array
    {
        return [
            'schema_version' => 2,
            'request_id' => (string) Str::uuid(),
            'installation_id' => $this->installationId,
            'license_id' => $this->license->license_id,
            'current_lease_id' => $lease['payload']['lease_id'],
            'current_lease_sequence' => $lease['payload']['sequence'],
            'current_lease_epoch' => $lease['payload']['epoch'],
            'client_time' => now()->utc()->toIso8601String(),
            'application_version' => '2.0.0',
            'machine_name' => 'OFFICE-SERVER-01',
        ];
    }

    private function authenticatedPost(
        string $url,
        array $data,
        array $credential,
    ) {
        $path = parse_url($url, PHP_URL_PATH);
        $body = json_encode(
            $data,
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );
        $canonical = implode("\n", [
            'POST',
            $path,
            $data['request_id'],
            $data['installation_id'],
            $data['client_time'],
            hash('sha256', $body),
        ]);
        $secret = base64_decode($credential['credential'], true);
        $signature = base64_encode(hash_hmac(
            'sha256',
            $canonical,
            $secret,
            true,
        ));

        return $this->withHeaders([
            'X-License-Request-ID' => $data['request_id'],
            'X-Installation-ID' => $data['installation_id'],
            'X-Device-Timestamp' => $data['client_time'],
            'X-Device-Credential-ID' => $credential['credential_id'],
            'X-Device-Signature' => $signature,
        ])->postJson($url, $data);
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

    private function createLicense(): License
    {
        $customer = Customer::query()->create([
            'customer_code' => 'CUS-V2-API',
            'name' => 'Commercial V2 API Customer',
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

        return $license;
    }
}
