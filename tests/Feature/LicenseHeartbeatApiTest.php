<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\License;
use App\Models\LicenseEvent;
use App\Models\LicenseInstallation;
use App\Models\Module;
use App\Models\Plan;
use App\Models\Product;
use App\Services\Licensing\LicenseLeaseSigner;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class LicenseHeartbeatApiTest extends TestCase
{
    use RefreshDatabase;

    private string $signingDirectory;

    private string $privateKeyPath;

    private string $publicKeyPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->signingDirectory = storage_path(
            'framework/testing/heartbeat-signing-'.Str::uuid(),
        );
        $this->privateKeyPath =
            $this->signingDirectory.'/private.key';
        $this->publicKeyPath =
            $this->signingDirectory.'/public.key';

        config([
            'license.signing.private_key_path' =>
                $this->privateKeyPath,
            'license.signing.public_key_path' =>
                $this->publicKeyPath,
            'license.lease.days' => 14,
            'license.lease.issuer' =>
                'test-license-server',
        ]);

        $keyPair = sodium_crypto_sign_keypair();

        mkdir($this->signingDirectory, 0700, true);

        file_put_contents(
            $this->privateKeyPath,
            base64_encode(
                sodium_crypto_sign_secretkey($keyPair),
            ),
        );

        file_put_contents(
            $this->publicKeyPath,
            base64_encode(
                sodium_crypto_sign_publickey($keyPair),
            ),
        );
    }

    protected function tearDown(): void
    {
        @unlink($this->privateKeyPath);
        @unlink($this->publicKeyPath);
        @rmdir($this->signingDirectory);

        parent::tearDown();
    }

    public function test_heartbeat_request_is_validated_and_audited(): void
    {
        $this->postJson(route('api.v1.heartbeat'), [])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath(
                'error.code',
                'VALIDATION_FAILED',
            );

        $this->assertDatabaseHas('license_events', [
            'event_type' => 'heartbeat.failed',
            'outcome' => LicenseEvent::OUTCOME_FAILURE,
            'source' => LicenseEvent::SOURCE_API,
        ]);
    }

    public function test_valid_heartbeat_updates_installation_and_returns_renewed_lease(): void
    {
        [$license, $installation, $moduleA, $moduleB] =
            $this->createFixture();

        $oldSeenAt = now()->subDay();

        $installation->update([
            'last_seen_at' => $oldSeenAt,
            'machine_name' => 'OLD-SERVER',
            'application_version' => '0.9.0',
        ]);

        $currentLease = $this->leaseFor(
            $license,
            $installation,
        );

        $response = $this->postJson(
            route('api.v1.heartbeat'),
            $this->payload(
                $installation,
                $currentLease,
                [
                    'machine_name' =>
                        'OFFICE-SERVER-UPDATED',
                    'application_version' => '1.2.0',
                ],
            ),
        )
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath(
                'data.installation_id',
                $installation->installation_id,
            )
            ->assertJsonPath(
                'data.license.status',
                License::STATUS_ACTIVE,
            )
            ->assertJsonPath(
                'data.license.access_mode',
                'full',
            )
            ->assertJsonPath(
                'data.modules.0',
                $moduleA->code,
            )
            ->assertJsonPath(
                'data.modules.1',
                $moduleB->code,
            )
            ->assertJsonStructure([
                'data' => [
                    'lease' => [
                        'algorithm',
                        'key_id',
                        'payload',
                        'signature',
                        'issued_at',
                        'valid_until',
                    ],
                ],
            ]);

        $installation->refresh();
        $license->refresh();

        $this->assertTrue(
            $installation->last_seen_at->greaterThan(
                $oldSeenAt,
            ),
        );
        $this->assertSame(
            'OFFICE-SERVER-UPDATED',
            $installation->machine_name,
        );
        $this->assertSame(
            '1.2.0',
            $installation->application_version,
        );
        $this->assertNotNull($license->last_issued_at);

        $renewedLease = $response->json('data.lease');
        $claims = app(LicenseLeaseSigner::class)->verify(
            $renewedLease['payload'],
            $renewedLease['signature'],
        );

        $this->assertSame(
            $installation->installation_id,
            $claims['installation_id'],
        );
        $this->assertSame(
            $license->license_id,
            $claims['license_id'],
        );

        $this->assertDatabaseHas('license_events', [
            'license_id' => $license->id,
            'license_installation_id' =>
                $installation->id,
            'event_type' => 'heartbeat.succeeded',
            'outcome' => LicenseEvent::OUTCOME_SUCCESS,
        ]);
    }

    public function test_tampered_and_expired_leases_are_rejected(): void
    {
        [$license, $installation] =
            $this->createFixture();

        $lease = $this->leaseFor(
            $license,
            $installation,
        );

        $this->postJson(
            route('api.v1.heartbeat'),
            $this->payload(
                $installation,
                array_merge(
                    $lease,
                    ['payload' => $lease['payload'].'x'],
                ),
            ),
        )
            ->assertUnauthorized()
            ->assertJsonPath(
                'error.code',
                'LEASE_INVALID',
            );

        $expiredLease = $this->leaseFor(
            $license,
            $installation,
            CarbonImmutable::now('UTC')->subDays(15),
        );

        $this->postJson(
            route('api.v1.heartbeat'),
            $this->payload(
                $installation,
                $expiredLease,
            ),
        )
            ->assertUnauthorized()
            ->assertJsonPath(
                'error.code',
                'LEASE_EXPIRED',
            );

        $this->assertDatabaseMissing('license_events', [
            'license_installation_id' =>
                $installation->id,
            'event_type' => 'heartbeat.succeeded',
        ]);
    }

    public function test_lease_claims_must_match_installation_and_license(): void
    {
        [$license, $installation] =
            $this->createFixture('A');
        [$otherLicense, $otherInstallation] =
            $this->createFixture('B');

        $foreignLease = $this->leaseFor(
            $otherLicense,
            $otherInstallation,
        );

        $this->postJson(
            route('api.v1.heartbeat'),
            $this->payload(
                $installation,
                $foreignLease,
            ),
        )
            ->assertForbidden()
            ->assertJsonPath(
                'error.code',
                'LEASE_MISMATCH',
            );

        $this->assertDatabaseMissing('license_events', [
            'license_installation_id' =>
                $installation->id,
            'event_type' => 'heartbeat.succeeded',
        ]);
    }

    public function test_disabled_and_revoked_installations_are_rejected(): void
    {
        [$license, $installation] =
            $this->createFixture();
        $lease = $this->leaseFor(
            $license,
            $installation,
        );

        foreach ([
            LicenseInstallation::STATUS_DISABLED,
            LicenseInstallation::STATUS_REVOKED,
        ] as $status) {
            $installation->update([
                'status' => $status,
                'revoked_at' =>
                    $status
                    === LicenseInstallation::STATUS_REVOKED
                        ? now()
                        : null,
            ]);

            $this->postJson(
                route('api.v1.heartbeat'),
                $this->payload(
                    $installation,
                    $lease,
                ),
            )
                ->assertForbidden()
                ->assertJsonPath(
                    'error.code',
                    'INSTALLATION_UNAVAILABLE',
                );
        }
    }

    public function test_customer_product_and_license_state_are_enforced(): void
    {
        [$license, $installation] =
            $this->createFixture();
        $lease = $this->leaseFor(
            $license,
            $installation,
        );

        $license->customer->update([
            'status' => Customer::STATUS_SUSPENDED,
        ]);

        $this->postJson(
            route('api.v1.heartbeat'),
            $this->payload($installation, $lease),
        )
            ->assertForbidden()
            ->assertJsonPath(
                'error.code',
                'CUSTOMER_SUSPENDED',
            );

        $license->customer->update([
            'status' => Customer::STATUS_ACTIVE,
        ]);
        $license->product->update(['is_active' => false]);

        $this->postJson(
            route('api.v1.heartbeat'),
            $this->payload($installation, $lease),
        )
            ->assertForbidden()
            ->assertJsonPath(
                'error.code',
                'PRODUCT_INACTIVE',
            );

        $license->product->update(['is_active' => true]);
        $license->update([
            'status' => License::STATUS_SUSPENDED,
        ]);

        $this->postJson(
            route('api.v1.heartbeat'),
            $this->payload($installation, $lease),
        )
            ->assertForbidden()
            ->assertJsonPath(
                'error.code',
                'LICENSE_SUSPENDED',
            );
    }

    public function test_signing_failure_rolls_back_heartbeat_update(): void
    {
        [$license, $installation] =
            $this->createFixture();

        $oldSeenAt = now()->subDay()->startOfSecond();

        $installation->update([
            'last_seen_at' => $oldSeenAt,
        ]);

        $lease = $this->leaseFor(
            $license,
            $installation,
        );

        @unlink($this->privateKeyPath);

        $this->postJson(
            route('api.v1.heartbeat'),
            $this->payload($installation, $lease),
        )
            ->assertStatus(503)
            ->assertJsonPath(
                'error.code',
                'SIGNING_UNAVAILABLE',
            );

        $this->assertTrue(
            $installation
                ->fresh()
                ->last_seen_at
                ->equalTo($oldSeenAt),
        );

        $this->assertDatabaseMissing('license_events', [
            'license_installation_id' =>
                $installation->id,
            'event_type' => 'heartbeat.succeeded',
        ]);
    }

    public function test_heartbeat_endpoint_is_rate_limited(): void
    {
        [$license, $installation] =
            $this->createFixture();

        $lease = $this->leaseFor(
            $license,
            $installation,
        );
        $payload = $this->payload(
            $installation,
            $lease,
        );

        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->postJson(
                route('api.v1.heartbeat'),
                $payload,
            )->assertOk();
        }

        $this->postJson(
            route('api.v1.heartbeat'),
            $payload,
        )->assertStatus(429);
    }

    private function createFixture(
        string $suffix = 'A',
    ): array {
        $customer = Customer::query()->create([
            'customer_code' => "CUS-HB-{$suffix}",
            'name' => "عميل Heartbeat {$suffix}",
            'status' => Customer::STATUS_ACTIVE,
        ]);

        $product = Product::query()->create([
            'code' => 'decor-office-'.Str::lower($suffix),
            'name_ar' => "ديكور أوفيس {$suffix}",
            'name_en' => "Decor Office {$suffix}",
            'is_active' => true,
        ]);

        $plan = Plan::query()->create([
            'product_id' => $product->id,
            'code' => 'professional-'.Str::lower($suffix),
            'name_ar' => "الاحترافية {$suffix}",
            'name_en' => "Professional {$suffix}",
            'default_max_users' => 10,
            'is_custom' => false,
            'is_active' => true,
        ]);

        $moduleA = Module::query()->create([
            'product_id' => $product->id,
            'code' => 'clients_'.Str::lower($suffix),
            'name_ar' => "العملاء {$suffix}",
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $moduleB = Module::query()->create([
            'product_id' => $product->id,
            'code' => 'projects_'.Str::lower($suffix),
            'name_ar' => "المشروعات {$suffix}",
            'sort_order' => 2,
            'is_active' => true,
        ]);

        $plan->modules()->sync([
            $moduleA->id,
            $moduleB->id,
        ]);

        $license = License::query()->create([
            'license_id' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'plan_id' => $plan->id,
            'license_model' =>
                License::MODEL_SUBSCRIPTION,
            'status' => License::STATUS_ACTIVE,
            'max_users' => 10,
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addYear(),
        ]);

        $license->modules()->sync([
            $moduleA->id,
            $moduleB->id,
        ]);

        $installation = $license->installations()->create([
            'installation_id' => (string) Str::uuid(),
            'status' =>
                LicenseInstallation::STATUS_ACTIVE,
            'machine_name' => 'OFFICE-SERVER-01',
            'application_version' => '1.0.0',
            'activated_at' => now()->subDay(),
            'first_seen_at' => now()->subDay(),
            'last_seen_at' => now()->subHour(),
            'last_ip_address' => '192.168.1.10',
        ]);

        $license->load([
            'customer',
            'product',
            'plan',
            'modules',
        ]);

        return [
            $license,
            $installation,
            $moduleA,
            $moduleB,
        ];
    }

    private function leaseFor(
        License $license,
        LicenseInstallation $installation,
        ?CarbonImmutable $issuedAt = null,
    ): array {
        return app(LicenseLeaseSigner::class)->issue(
            $license,
            $installation,
            $license->modules
                ->pluck('code')
                ->values()
                ->all(),
            $issuedAt,
        );
    }

    private function payload(
        LicenseInstallation $installation,
        array $lease,
        array $overrides = [],
    ): array {
        return array_merge([
            'installation_id' =>
                $installation->installation_id,
            'lease' => [
                'payload' => $lease['payload'],
                'signature' => $lease['signature'],
            ],
            'machine_name' => $installation->machine_name,
            'application_version' =>
                $installation->application_version,
        ], $overrides);
    }
}
