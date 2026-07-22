<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\License;
use App\Models\LicenseEvent;
use App\Models\LicenseInstallation;
use App\Models\Module;
use App\Models\Plan;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class LicenseActivationApiTest extends TestCase
{
    use RefreshDatabase;

    private string $signingDirectory;

    private string $privateKeyPath;

    private string $publicKeyPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->signingDirectory = storage_path(
            'framework/testing/activation-signing-'.Str::uuid(),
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

    public function test_activation_request_is_validated_and_audited(): void
    {
        $this->postJson(route('api.v1.activate'), [])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');

        $this->assertDatabaseHas('license_events', [
            'event_type' => 'activation.failed',
            'outcome' => LicenseEvent::OUTCOME_FAILURE,
            'source' => LicenseEvent::SOURCE_API,
        ]);
    }

    public function test_valid_activation_creates_installation_and_returns_entitlements(): void
    {
        [$license, $moduleA, $moduleB] = $this->createLicense();
        $installationId = (string) Str::uuid();

        $this->postJson(
            route('api.v1.activate'),
            $this->payload($license, $installationId),
        )
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.created', true)
            ->assertJsonPath('data.installation_id', $installationId)
            ->assertJsonPath('data.license.status', License::STATUS_ACTIVE)
            ->assertJsonPath('data.license.access_mode', 'full')
            ->assertJsonPath('data.license.max_users', 10)
            ->assertJsonPath('data.product.code', $license->product->code)
            ->assertJsonPath('data.modules.0', $moduleA->code)
            ->assertJsonPath('data.modules.1', $moduleB->code)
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

        $installation = LicenseInstallation::query()->firstOrFail();

        $this->assertSame($license->id, $installation->license_id);
        $this->assertSame(
            LicenseInstallation::STATUS_ACTIVE,
            $installation->status,
        );
        $this->assertNotNull($installation->activated_at);
        $this->assertNotNull($installation->first_seen_at);
        $this->assertNotNull($installation->last_seen_at);

        $this->assertDatabaseHas('license_events', [
            'license_id' => $license->id,
            'license_installation_id' => $installation->id,
            'event_type' => 'activation.succeeded',
            'outcome' => LicenseEvent::OUTCOME_SUCCESS,
        ]);
    }

    public function test_repeated_activation_is_idempotent(): void
    {
        [$license] = $this->createLicense();
        $installationId = (string) Str::uuid();
        $payload = $this->payload($license, $installationId);

        $this->postJson(route('api.v1.activate'), $payload)
            ->assertCreated()
            ->assertJsonPath('data.created', true);

        $this->postJson(route('api.v1.activate'), array_merge(
            $payload,
            [
                'machine_name' => 'OFFICE-SERVER-UPDATED',
                'application_version' => '1.1.0',
            ],
        ))
            ->assertOk()
            ->assertJsonPath('data.created', false);

        $this->assertDatabaseCount('license_installations', 1);

        $installation = LicenseInstallation::query()->firstOrFail();

        $this->assertSame(
            'OFFICE-SERVER-UPDATED',
            $installation->machine_name,
        );
        $this->assertSame('1.1.0', $installation->application_version);

        $this->assertSame(
            2,
            LicenseEvent::query()
                ->where('event_type', 'activation.succeeded')
                ->count(),
        );
    }

    public function test_unknown_license_is_rejected_and_audited(): void
    {
        $licenseId = (string) Str::uuid();

        $this->postJson(route('api.v1.activate'), [
            'license_id' => $licenseId,
            'installation_id' => (string) Str::uuid(),
            'product_code' => 'decor-office',
            'machine_name' => 'OFFICE-SERVER-01',
            'application_version' => '1.0.0',
        ])
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'LICENSE_NOT_FOUND');

        $event = LicenseEvent::query()
            ->where('event_type', 'activation.failed')
            ->firstOrFail();

        $this->assertNull($event->license_id);
        $this->assertSame('license_not_found', $event->context['reason']);
    }

    public function test_customer_product_and_product_code_are_enforced(): void
    {
        [$license] = $this->createLicense();
        $installationId = (string) Str::uuid();

        $license->customer->update([
            'status' => Customer::STATUS_SUSPENDED,
        ]);

        $this->postJson(
            route('api.v1.activate'),
            $this->payload($license, $installationId),
        )
            ->assertForbidden()
            ->assertJsonPath('error.code', 'CUSTOMER_SUSPENDED');

        $license->customer->update([
            'status' => Customer::STATUS_ACTIVE,
        ]);
        $license->product->update(['is_active' => false]);

        $this->postJson(
            route('api.v1.activate'),
            $this->payload($license, $installationId),
        )
            ->assertForbidden()
            ->assertJsonPath('error.code', 'PRODUCT_INACTIVE');

        $license->product->update(['is_active' => true]);
        $payload = $this->payload($license, $installationId);
        $payload['product_code'] = 'other-product';

        $this->postJson(route('api.v1.activate'), $payload)
            ->assertForbidden()
            ->assertJsonPath('error.code', 'PRODUCT_MISMATCH');

        $this->assertDatabaseCount('license_installations', 0);
    }

    public function test_unavailable_license_dates_and_statuses_are_rejected(): void
    {
        [$license] = $this->createLicense();

        $cases = [
            [
                ['starts_at' => now()->addDay()],
                'LICENSE_NOT_STARTED',
            ],
            [
                [
                    'starts_at' => now()->subYear(),
                    'expires_at' => now()->subDay(),
                    'status' => License::STATUS_ACTIVE,
                ],
                'LICENSE_EXPIRED',
            ],
            [
                [
                    'expires_at' => now()->addYear(),
                    'status' => License::STATUS_SUSPENDED,
                ],
                'LICENSE_SUSPENDED',
            ],
            [
                [
                    'status' => License::STATUS_GRACE,
                    'expires_at' => now()->subMonth(),
                    'grace_ends_at' => now()->subDay(),
                ],
                'GRACE_EXPIRED',
            ],
        ];

        foreach ($cases as [$changes, $expectedCode]) {
            $license->update($changes);

            $this->postJson(
                route('api.v1.activate'),
                $this->payload($license, (string) Str::uuid()),
            )
                ->assertForbidden()
                ->assertJsonPath('error.code', $expectedCode);
        }

        $this->assertDatabaseCount('license_installations', 0);
    }

    public function test_grace_and_read_only_licenses_can_activate(): void
    {
        [$license] = $this->createLicense();

        $license->update([
            'status' => License::STATUS_GRACE,
            'expires_at' => now()->subDay(),
            'grace_ends_at' => now()->addWeek(),
        ]);

        $this->postJson(
            route('api.v1.activate'),
            $this->payload($license, (string) Str::uuid()),
        )
            ->assertCreated()
            ->assertJsonPath('data.license.access_mode', 'full');

        $license->update([
            'status' => License::STATUS_READ_ONLY,
            'expires_at' => now()->addYear(),
            'grace_ends_at' => null,
        ]);

        $this->postJson(
            route('api.v1.activate'),
            $this->payload($license, (string) Str::uuid()),
        )
            ->assertCreated()
            ->assertJsonPath('data.license.access_mode', 'read_only');
    }

    public function test_inactive_or_foreign_installation_is_rejected(): void
    {
        [$license] = $this->createLicense();
        [$otherLicense] = $this->createLicense('OTHER');

        $disabled = $license->installations()->create([
            'installation_id' => (string) Str::uuid(),
            'status' => LicenseInstallation::STATUS_DISABLED,
            'machine_name' => 'DISABLED-SERVER',
        ]);

        $this->postJson(
            route('api.v1.activate'),
            $this->payload($license, $disabled->installation_id),
        )
            ->assertForbidden()
            ->assertJsonPath('error.code', 'INSTALLATION_UNAVAILABLE');

        $foreign = $otherLicense->installations()->create([
            'installation_id' => (string) Str::uuid(),
            'status' => LicenseInstallation::STATUS_ACTIVE,
            'machine_name' => 'OTHER-SERVER',
        ]);

        $this->postJson(
            route('api.v1.activate'),
            $this->payload($license, $foreign->installation_id),
        )
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'INSTALLATION_CONFLICT');
    }

    public function test_activation_endpoint_is_rate_limited(): void
    {
        $payload = [
            'license_id' => (string) Str::uuid(),
            'installation_id' => (string) Str::uuid(),
            'product_code' => 'decor-office',
            'machine_name' => 'RATE-LIMIT-SERVER',
            'application_version' => '1.0.0',
        ];

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson(route('api.v1.activate'), $payload)
                ->assertNotFound();
        }

        $this->postJson(route('api.v1.activate'), $payload)
            ->assertStatus(429);
    }

    public function test_activation_fails_safely_when_signing_key_is_missing(): void
    {
        [$license] = $this->createLicense();

        @unlink($this->privateKeyPath);

        $this->postJson(
            route('api.v1.activate'),
            $this->payload($license, (string) Str::uuid()),
        )
            ->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertJsonPath(
                'error.code',
                'SIGNING_UNAVAILABLE',
            );

        $this->assertDatabaseCount(
            'license_installations',
            0,
        );

        $this->assertDatabaseHas('license_events', [
            'license_id' => $license->id,
            'event_type' => 'activation.failed',
            'outcome' => LicenseEvent::OUTCOME_FAILURE,
        ]);
    }
    private function createLicense(string $suffix = 'A'): array
    {
        $customer = Customer::query()->create([
            'customer_code' => "CUS-ACT-{$suffix}",
            'name' => "عميل التفعيل {$suffix}",
            'status' => Customer::STATUS_ACTIVE,
        ]);

        $product = Product::query()->create([
            'code' => "decor-office-".Str::lower($suffix),
            'name_ar' => "ديكور أوفيس {$suffix}",
            'name_en' => "Decor Office {$suffix}",
            'is_active' => true,
        ]);

        $plan = Plan::query()->create([
            'product_id' => $product->id,
            'code' => "professional-".Str::lower($suffix),
            'name_ar' => "الاحترافية {$suffix}",
            'name_en' => "Professional {$suffix}",
            'default_max_users' => 10,
            'is_custom' => false,
            'is_active' => true,
        ]);

        $moduleA = Module::query()->create([
            'product_id' => $product->id,
            'code' => "clients_".Str::lower($suffix),
            'name_ar' => "العملاء {$suffix}",
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $moduleB = Module::query()->create([
            'product_id' => $product->id,
            'code' => "projects_".Str::lower($suffix),
            'name_ar' => "المشروعات {$suffix}",
            'sort_order' => 2,
            'is_active' => false,
        ]);

        $plan->modules()->sync([$moduleA->id, $moduleB->id]);

        $license = License::query()->create([
            'license_id' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'plan_id' => $plan->id,
            'license_model' => License::MODEL_SUBSCRIPTION,
            'status' => License::STATUS_ACTIVE,
            'max_users' => 10,
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addYear(),
        ]);

        $license->modules()->sync([$moduleA->id, $moduleB->id]);
        $license->load(['customer', 'product', 'plan', 'modules']);

        return [$license, $moduleA, $moduleB];
    }

    private function payload(
        License $license,
        string $installationId,
    ): array {
        return [
            'license_id' => $license->license_id,
            'installation_id' => $installationId,
            'product_code' => $license->product->code,
            'machine_name' => 'OFFICE-SERVER-01',
            'application_version' => '1.0.0',
        ];
    }
}
