<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\License;
use App\Models\LicenseEvent;
use App\Models\LicenseInstallation;
use App\Models\Plan;
use App\Models\Product;
use App\Services\Licensing\LicenseLeaseSigner;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class LicenseDeactivationApiTest extends TestCase
{
    use RefreshDatabase;

    private string $signingDirectory;

    private string $privateKeyPath;

    private string $publicKeyPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->signingDirectory = storage_path(
            'framework/testing/deactivation-signing-'.Str::uuid(),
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

    public function test_deactivation_request_is_validated_and_audited(): void
    {
        $this->postJson(route('api.v1.deactivate'), [])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath(
                'error.code',
                'VALIDATION_FAILED',
            );

        $this->assertDatabaseHas('license_events', [
            'event_type' => 'deactivation.failed',
            'outcome' => LicenseEvent::OUTCOME_FAILURE,
            'source' => LicenseEvent::SOURCE_API,
        ]);
    }

    public function test_valid_deactivation_disables_installation_and_audits(): void
    {
        [$license, $installation] = $this->createFixture();
        $lease = $this->leaseFor($license, $installation);

        $this->postJson(
            route('api.v1.deactivate'),
            $this->payload(
                $installation,
                $lease,
                ['reason' => 'نقل البرنامج إلى جهاز جديد'],
            ),
        )
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.deactivated', true)
            ->assertJsonPath(
                'data.status',
                LicenseInstallation::STATUS_DISABLED,
            )
            ->assertJsonPath(
                'data.installation_id',
                $installation->installation_id,
            );

        $installation->refresh();

        $this->assertSame(
            LicenseInstallation::STATUS_DISABLED,
            $installation->status,
        );
        $this->assertNotNull($installation->last_seen_at);
        $this->assertSame(
            'نقل البرنامج إلى جهاز جديد',
            $installation->metadata['deactivation']['reason'],
        );

        $this->assertDatabaseHas('license_events', [
            'license_id' => $license->id,
            'license_installation_id' => $installation->id,
            'event_type' => 'deactivation.succeeded',
            'outcome' => LicenseEvent::OUTCOME_SUCCESS,
        ]);
    }

    public function test_repeated_deactivation_is_idempotent(): void
    {
        [$license, $installation] = $this->createFixture();
        $lease = $this->leaseFor($license, $installation);

        $this->postJson(
            route('api.v1.deactivate'),
            $this->payload($installation, $lease),
        )
            ->assertOk()
            ->assertJsonPath('data.deactivated', true);

        $this->postJson(
            route('api.v1.deactivate'),
            $this->payload($installation, $lease),
        )
            ->assertOk()
            ->assertJsonPath('data.deactivated', false)
            ->assertJsonPath(
                'data.status',
                LicenseInstallation::STATUS_DISABLED,
            );

        $this->assertSame(
            2,
            LicenseEvent::query()
                ->where('event_type', 'deactivation.succeeded')
                ->where(
                    'license_installation_id',
                    $installation->id,
                )
                ->count(),
        );
    }

    public function test_invalid_expired_and_foreign_leases_are_rejected(): void
    {
        [$license, $installation] = $this->createFixture('A');
        [$otherLicense, $otherInstallation] =
            $this->createFixture('B');

        $lease = $this->leaseFor($license, $installation);

        $this->postJson(
            route('api.v1.deactivate'),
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
            route('api.v1.deactivate'),
            $this->payload($installation, $expiredLease),
        )
            ->assertUnauthorized()
            ->assertJsonPath(
                'error.code',
                'LEASE_EXPIRED',
            );

        $foreignLease = $this->leaseFor(
            $otherLicense,
            $otherInstallation,
        );

        $this->postJson(
            route('api.v1.deactivate'),
            $this->payload($installation, $foreignLease),
        )
            ->assertForbidden()
            ->assertJsonPath(
                'error.code',
                'LEASE_MISMATCH',
            );

        $this->assertSame(
            LicenseInstallation::STATUS_ACTIVE,
            $installation->fresh()->status,
        );
    }

    public function test_revoked_and_transferred_installations_are_rejected(): void
    {
        foreach ([
            LicenseInstallation::STATUS_REVOKED,
            LicenseInstallation::STATUS_TRANSFERRED,
        ] as $status) {
            [$license, $installation] =
                $this->createFixture(Str::upper($status));

            $lease = $this->leaseFor(
                $license,
                $installation,
            );

            $installation->update([
                'status' => $status,
                'revoked_at' =>
                    $status
                    === LicenseInstallation::STATUS_REVOKED
                        ? now()
                        : null,
            ]);

            $this->postJson(
                route('api.v1.deactivate'),
                $this->payload($installation, $lease),
            )
                ->assertForbidden()
                ->assertJsonPath(
                    'error.code',
                    'INSTALLATION_UNAVAILABLE',
                );
        }
    }

    public function test_verification_unavailable_does_not_change_installation(): void
    {
        [$license, $installation] = $this->createFixture();
        $lease = $this->leaseFor($license, $installation);

        @unlink($this->publicKeyPath);
        @unlink($this->privateKeyPath);

        $this->postJson(
            route('api.v1.deactivate'),
            $this->payload($installation, $lease),
        )
            ->assertStatus(503)
            ->assertJsonPath(
                'error.code',
                'SIGNING_UNAVAILABLE',
            );

        $this->assertSame(
            LicenseInstallation::STATUS_ACTIVE,
            $installation->fresh()->status,
        );
    }

    public function test_deactivation_endpoint_is_rate_limited(): void
    {
        [$license, $installation] = $this->createFixture();
        $lease = $this->leaseFor($license, $installation);
        $payload = $this->payload($installation, $lease);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson(
                route('api.v1.deactivate'),
                $payload,
            )->assertOk();
        }

        $this->postJson(
            route('api.v1.deactivate'),
            $payload,
        )->assertStatus(429);
    }


    private function createFixture(string $suffix = 'A'): array
    {
        $normalizedSuffix = Str::lower(
            preg_replace('/[^a-z0-9]+/i', '-', $suffix) ?? 'a',
        );

        $customer = Customer::query()->create([
            'customer_code' => 'CUS-DEACT-'.Str::upper($normalizedSuffix),
            'name' => "عميل إلغاء التفعيل {$suffix}",
            'status' => Customer::STATUS_ACTIVE,
        ]);

        $product = Product::query()->create([
            'code' => 'decor-office-'.$normalizedSuffix,
            'name_ar' => "ديكور أوفيس {$suffix}",
            'name_en' => "Decor Office {$suffix}",
            'is_active' => true,
        ]);

        $plan = Plan::query()->create([
            'product_id' => $product->id,
            'code' => 'professional-'.$normalizedSuffix,
            'name_ar' => "الاحترافية {$suffix}",
            'name_en' => "Professional {$suffix}",
            'default_max_users' => 10,
            'is_custom' => false,
            'is_active' => true,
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
            'metadata' => ['existing' => 'preserved'],
        ]);

        $license->load(['product', 'plan', 'modules']);

        return [$license, $installation];
    }

    private function leaseFor(
        License $license,
        LicenseInstallation $installation,
        ?CarbonImmutable $issuedAt = null,
    ): array {
        return app(LicenseLeaseSigner::class)->issue(
            $license,
            $installation,
            [],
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
            'reason' => null,
        ], $overrides);
    }
}
