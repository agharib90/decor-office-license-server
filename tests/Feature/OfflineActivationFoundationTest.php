<?php

namespace Tests\Feature;

use App\Exceptions\OfflineActivationException;
use App\Models\Customer;
use App\Models\License;
use App\Models\Plan;
use App\Models\Product;
use App\Services\Licensing\OfflineActivationCipher;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\TestCase;

class OfflineActivationFoundationTest extends TestCase
{
    use RefreshDatabase;

    private string $directory;

    private string $privateKeyPath;

    private string $publicKeyPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = storage_path(
            'framework/testing/offline-encryption-'
            .Str::uuid(),
        );
        $this->privateKeyPath =
            $this->directory.'/private.key';
        $this->publicKeyPath =
            $this->directory.'/public.key';

        config([
            'license.offline.format_version' => 1,
            'license.offline.default_deployment_mode' => License::DEPLOYMENT_LOCAL_HARDWARE,
            'license.offline.encryption.private_key_path' => $this->privateKeyPath,
            'license.offline.encryption.public_key_path' => $this->publicKeyPath,
        ]);
    }

    protected function tearDown(): void
    {
        @unlink($this->privateKeyPath);
        @unlink($this->publicKeyPath);
        @rmdir($this->directory);

        parent::tearDown();
    }

    public function test_command_generates_x25519_key_pair_without_printing_private_key(): void
    {
        $exitCode = Artisan::call(
            'license:generate-encryption-key',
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
            SODIUM_CRYPTO_BOX_SECRETKEYBYTES,
            strlen($privateKey),
        );
        $this->assertSame(
            SODIUM_CRYPTO_BOX_PUBLICKEYBYTES,
            strlen($publicKey),
        );
        $this->assertSame(
            sodium_crypto_box_publickey_from_secretkey(
                $privateKey,
            ),
            $publicKey,
        );

        $cipher = app(OfflineActivationCipher::class);
        $output = Artisan::output();

        $this->assertStringContainsString(
            'Key ID: '.$cipher->keyId(),
            $output,
        );
        $this->assertStringContainsString(
            'The private encryption key value was not printed.',
            $output,
        );
        $this->assertStringNotContainsString(
            base64_encode($privateKey),
            $output,
        );

        $this->assertSame(
            1,
            Artisan::call(
                'license:generate-encryption-key',
            ),
        );
    }

    public function test_encrypted_activation_request_is_decrypted_and_tampering_is_rejected(): void
    {
        Artisan::call(
            'license:generate-encryption-key',
        );

        $deviceKeyPair = sodium_crypto_box_keypair();
        $devicePublicKey =
            sodium_crypto_box_publickey($deviceKeyPair);

        $payload = $this->activationRequestPayload(
            base64_encode($devicePublicKey),
        );

        $cipher = app(OfflineActivationCipher::class);
        $serverPublicKey = base64_decode(
            $cipher->publicKeyBase64(),
            true,
        );

        $envelope = [
            'format' => OfflineActivationCipher::ACTIVATION_REQUEST_FORMAT,
            'version' => 1,
            'algorithm' => OfflineActivationCipher::ALGORITHM,
            'recipient_key_id' => $cipher->keyId(),
            'ciphertext' => $this->base64UrlEncode(
                sodium_crypto_box_seal(
                    json_encode(
                        $payload,
                        JSON_THROW_ON_ERROR
                        | JSON_UNESCAPED_SLASHES,
                    ),
                    $serverPublicKey,
                ),
            ),
        ];

        $decrypted = $cipher->decryptActivationRequest(
            json_encode(
                $envelope,
                JSON_THROW_ON_ERROR,
            ),
        );

        $this->assertSame($payload, $decrypted);

        $rawCiphertext = $this->base64UrlDecode(
            $envelope['ciphertext'],
        );
        $rawCiphertext[0] =
            chr(ord($rawCiphertext[0]) ^ 1);
        $envelope['ciphertext'] =
            $this->base64UrlEncode($rawCiphertext);

        try {
            $cipher->decryptActivationRequest($envelope);
            $this->fail(
                'Tampered activation request was accepted.',
            );
        } catch (OfflineActivationException $exception) {
            $this->assertSame(
                'OFFLINE_FILE_INVALID',
                $exception->errorCode,
            );
        }
    }

    public function test_license_package_is_encrypted_for_only_the_requested_installation(): void
    {
        Artisan::call(
            'license:generate-encryption-key',
        );

        $deviceKeyPair = sodium_crypto_box_keypair();
        $devicePublicKey =
            sodium_crypto_box_publickey($deviceKeyPair);

        $payload = [
            'schema_version' => 1,
            'license_id' => (string) Str::uuid(),
            'installation_id' => (string) Str::uuid(),
            'product_code' => 'decor-office',
            'deployment_mode' => License::DEPLOYMENT_LOCAL_HARDWARE,
            'device_fingerprint' => hash('sha256', 'device-a'),
            'issued_at' => CarbonImmutable::now('UTC')
                ->toIso8601String(),
            'signed_license' => [
                'payload' => 'signed-payload',
                'signature' => 'signed-value',
            ],
        ];

        $cipher = app(OfflineActivationCipher::class);
        $envelope = $cipher->encryptLicensePackage(
            $payload,
            base64_encode($devicePublicKey),
        );

        $this->assertSame(
            OfflineActivationCipher::LICENSE_FILE_FORMAT,
            $envelope['format'],
        );
        $this->assertSame(
            $cipher->recipientKeyIdFromBase64(
                base64_encode($devicePublicKey),
            ),
            $envelope['recipient_key_id'],
        );

        $plaintext = sodium_crypto_box_seal_open(
            $this->base64UrlDecode(
                $envelope['ciphertext'],
            ),
            $deviceKeyPair,
        );

        $this->assertIsString($plaintext);
        $this->assertSame(
            $payload,
            json_decode(
                $plaintext,
                true,
                512,
                JSON_THROW_ON_ERROR,
            ),
        );

        $otherDeviceKeyPair =
            sodium_crypto_box_keypair();

        $this->assertFalse(
            sodium_crypto_box_seal_open(
                $this->base64UrlDecode(
                    $envelope['ciphertext'],
                ),
                $otherDeviceKeyPair,
            ),
        );
    }

    public function test_missing_server_encryption_key_fails_safely(): void
    {
        try {
            app(OfflineActivationCipher::class)->keyId();
            $this->fail(
                'Missing encryption key was accepted.',
            );
        } catch (OfflineActivationException $exception) {
            $this->assertSame(
                'OFFLINE_ENCRYPTION_UNAVAILABLE',
                $exception->errorCode,
            );
        }
    }

    public function test_retiring_encryption_key_is_accepted_during_rotation_overlap(): void
    {
        Artisan::call('license:generate-encryption-key');

        $activeCipher = app(OfflineActivationCipher::class);
        $activeKeyId = $activeCipher->keyId();
        $oldDirectory = $this->directory.'-retiring';
        mkdir($oldDirectory, 0700, true);
        $oldPrivatePath = $oldDirectory.'/private.key';
        $oldPublicPath = $oldDirectory.'/public.key';
        $oldKeyPair = sodium_crypto_box_keypair();
        $oldPrivate = sodium_crypto_box_secretkey($oldKeyPair);
        $oldPublic = sodium_crypto_box_publickey($oldKeyPair);
        file_put_contents($oldPrivatePath, base64_encode($oldPrivate));
        file_put_contents($oldPublicPath, base64_encode($oldPublic));
        $oldKeyId = 'x25519:'.substr(hash('sha256', $oldPublic), 0, 24);

        config(['license.offline.encryption.keys' => [[
            'key_id' => $oldKeyId,
            'private_key_path' => $oldPrivatePath,
            'public_key_path' => $oldPublicPath,
            'status' => 'retiring',
        ]]]);

        $devicePublicKey = sodium_crypto_box_publickey(
            sodium_crypto_box_keypair(),
        );
        $payload = $this->activationRequestPayload(
            base64_encode($devicePublicKey),
        );
        $envelope = [
            'format' => OfflineActivationCipher::ACTIVATION_REQUEST_FORMAT,
            'version' => 1,
            'algorithm' => OfflineActivationCipher::ALGORITHM,
            'recipient_key_id' => $oldKeyId,
            'ciphertext' => $this->base64UrlEncode(
                sodium_crypto_box_seal(
                    json_encode($payload, JSON_THROW_ON_ERROR),
                    $oldPublic,
                ),
            ),
        ];

        $this->assertSame(
            $payload,
            app(OfflineActivationCipher::class)
                ->decryptActivationRequest($envelope),
        );
        $this->assertSame($activeKeyId, $activeCipher->keyId());

        config([
            'license.offline.encryption.keys.0.revoked_at' => now()->toIso8601String(),
        ]);

        try {
            app(OfflineActivationCipher::class)
                ->decryptActivationRequest($envelope);
            $this->fail('A revoked encryption key was accepted.');
        } catch (OfflineActivationException $exception) {
            $this->assertSame(
                'OFFLINE_KEY_MISMATCH',
                $exception->errorCode,
            );
        } finally {
            @unlink($oldPrivatePath);
            @unlink($oldPublicPath);
            @rmdir($oldDirectory);
        }
    }

    public function test_license_supports_all_official_deployment_modes(): void
    {
        $customer = Customer::query()->create([
            'customer_code' => 'CUS-OFFLINE',
            'name' => 'عميل التفعيل المشفّر',
            'status' => Customer::STATUS_ACTIVE,
        ]);

        $product = Product::query()->create([
            'code' => 'decor-office-offline',
            'name_ar' => 'ديكور أوفيس',
            'name_en' => 'Decor Office',
            'is_active' => true,
        ]);

        $plan = Plan::query()->create([
            'product_id' => $product->id,
            'code' => 'professional-offline',
            'name_ar' => 'الاحترافية',
            'name_en' => 'Professional',
            'default_max_users' => 10,
            'is_custom' => false,
            'is_active' => true,
        ]);

        $license = License::query()->create([
            'license_id' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'plan_id' => $plan->id,
            'license_model' => License::MODEL_SUBSCRIPTION,
            'status' => License::STATUS_ACTIVE,
            'max_users' => 10,
            'starts_at' => now(),
            'expires_at' => now()->addYear(),
        ]);

        $this->assertSame(
            License::DEPLOYMENT_LOCAL_HARDWARE,
            $license->deployment_mode,
        );

        foreach (License::deploymentModes() as $mode) {
            $license->update([
                'deployment_mode' => $mode,
            ]);

            $this->assertSame(
                $mode,
                $license->fresh()->deployment_mode,
            );
        }
    }

    private function activationRequestPayload(
        string $devicePublicKeyBase64,
    ): array {
        return [
            'schema_version' => 1,
            'request_id' => (string) Str::uuid(),
            'installation_id' => (string) Str::uuid(),
            'product_code' => 'decor-office',
            'deployment_mode' => License::DEPLOYMENT_LOCAL_HARDWARE,
            'machine_name' => 'OFFICE-SERVER-01',
            'application_version' => '1.0.0',
            'device_fingerprint' => hash('sha256', 'device-a'),
            'device_public_key' => $devicePublicKeyBase64,
            'generated_at' => CarbonImmutable::now('UTC')
                ->toIso8601String(),
        ];
    }

    private function base64UrlEncode(
        string $value,
    ): string {
        return rtrim(
            strtr(base64_encode($value), '+/', '-_'),
            '=',
        );
    }

    private function base64UrlDecode(
        string $value,
    ): string {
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
