<?php

namespace Tests\Feature;

use App\Exceptions\LicenseSigningException;
use App\Models\License;
use App\Models\LicenseInstallation;
use App\Models\Plan;
use App\Models\Product;
use App\Services\Licensing\LicenseLeaseSigner;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\TestCase;

class LicenseLeaseSigningTest extends TestCase
{
    private string $directory;

    private string $privateKeyPath;

    private string $publicKeyPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = storage_path(
            'framework/testing/signing-'.Str::uuid(),
        );
        $this->privateKeyPath =
            $this->directory.'/private.key';
        $this->publicKeyPath =
            $this->directory.'/public.key';

        config([
            'license.lease.days' => 14,
            'license.lease.issuer' => 'test-license-server',
            'license.signing.private_key_path' =>
                $this->privateKeyPath,
            'license.signing.public_key_path' =>
                $this->publicKeyPath,
        ]);
    }

    protected function tearDown(): void
    {
        @unlink($this->privateKeyPath);
        @unlink($this->publicKeyPath);
        @rmdir($this->directory);

        parent::tearDown();
    }

    public function test_command_generates_valid_key_pair_without_printing_private_key(): void
    {
        $exitCode = Artisan::call(
            'license:generate-signing-key',
        );

        $this->assertSame(0, $exitCode);
        $this->assertFileExists($this->privateKeyPath);
        $this->assertFileExists($this->publicKeyPath);

        $privateKey = base64_decode(
            trim((string) file_get_contents(
                $this->privateKeyPath,
            )),
            true,
        );
        $publicKey = base64_decode(
            trim((string) file_get_contents(
                $this->publicKeyPath,
            )),
            true,
        );

        $this->assertIsString($privateKey);
        $this->assertIsString($publicKey);
        $this->assertSame(
            SODIUM_CRYPTO_SIGN_SECRETKEYBYTES,
            strlen($privateKey),
        );
        $this->assertSame(
            SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES,
            strlen($publicKey),
        );
        $this->assertSame(
            sodium_crypto_sign_publickey_from_secretkey(
                $privateKey,
            ),
            $publicKey,
        );

        $output = Artisan::output();

        $this->assertStringContainsString(
            'The private key value was not printed.',
            $output,
        );
        $this->assertStringNotContainsString(
            base64_encode($privateKey),
            $output,
        );

        $this->assertSame(
            1,
            Artisan::call('license:generate-signing-key'),
        );
    }

    public function test_lease_is_verifiable_tamper_resistant_and_clamped_to_expiry(): void
    {
        Artisan::call('license:generate-signing-key');

        $issuedAt = CarbonImmutable::parse(
            '2026-07-22T12:00:00Z',
        );

        [$license, $installation] = $this->licenseFixture(
            expiresAt: $issuedAt->addDays(3),
        );

        $signer = app(LicenseLeaseSigner::class);

        $lease = $signer->issue(
            $license,
            $installation,
            ['clients', 'projects'],
            $issuedAt,
        );

        $this->assertSame('Ed25519', $lease['algorithm']);
        $this->assertSame(
            $signer->keyId(),
            $lease['key_id'],
        );
        $this->assertSame(
            $issuedAt->addDays(3)->toIso8601String(),
            $lease['valid_until'],
        );

        $publicKey = base64_decode(
            $signer->publicKeyBase64(),
            true,
        );
        $signature = $this->base64UrlDecode(
            $lease['signature'],
        );

        $this->assertTrue(
            sodium_crypto_sign_verify_detached(
                $signature,
                $lease['payload'],
                $publicKey,
            ),
        );

        $payloadData = json_decode(
            $this->base64UrlDecode($lease['payload']),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        $this->assertSame(
            $lease['key_id'],
            $payloadData['key_id'],
        );
        $this->assertSame(
            ['clients', 'projects'],
            $payloadData['modules'],
        );

        $this->assertFalse(
            sodium_crypto_sign_verify_detached(
                $signature,
                $lease['payload'].'x',
                $publicKey,
            ),
        );

        $secondLease = $signer->issue(
            $license,
            $installation,
            ['clients'],
            $issuedAt->addMinute(),
        );

        $this->assertSame(
            $lease['key_id'],
            $secondLease['key_id'],
        );
    }

    public function test_missing_private_key_fails_safely(): void
    {
        [$license, $installation] =
            $this->licenseFixture();

        $this->expectException(
            LicenseSigningException::class,
        );

        app(LicenseLeaseSigner::class)->issue(
            $license,
            $installation,
            [],
        );
    }

    private function licenseFixture(
        ?CarbonImmutable $expiresAt = null,
    ): array {
        $product = new Product([
            'code' => 'decor-office',
            'name_ar' => 'ديكور أوفيس',
            'is_active' => true,
        ]);

        $plan = new Plan([
            'code' => 'professional',
            'name_ar' => 'الاحترافية',
        ]);

        $license = new License([
            'license_id' => (string) Str::uuid(),
            'license_model' => License::MODEL_SUBSCRIPTION,
            'status' => License::STATUS_ACTIVE,
            'max_users' => 10,
            'starts_at' => now()->subDay(),
            'expires_at' => $expiresAt ?? now()->addYear(),
        ]);

        $license->setRelation('product', $product);
        $license->setRelation('plan', $plan);

        $installation = new LicenseInstallation([
            'installation_id' => (string) Str::uuid(),
            'status' => LicenseInstallation::STATUS_ACTIVE,
            'machine_name' => 'OFFICE-SERVER-01',
        ]);

        return [$license, $installation];
    }

    private function base64UrlDecode(string $value): string
    {
        $padding = strlen($value) % 4;

        if ($padding !== 0) {
            $value .= str_repeat('=', 4 - $padding);
        }

        $decoded = base64_decode(
            strtr($value, '-_', '+/'),
            true,
        );

        $this->assertIsString($decoded);

        return $decoded;
    }
}
