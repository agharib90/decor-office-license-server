<?php

namespace Tests\Feature;

use App\Models\License;
use App\Models\LicenseEvent;
use App\Models\OfflineActivationRequest;
use App\Models\Product;
use App\Models\User;
use App\Services\Licensing\OfflineActivationCipher;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class OfflineActivationRequestImportTest extends TestCase
{
    use RefreshDatabase;

    private string $directory;

    private string $privateKeyPath;

    private string $publicKeyPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = storage_path(
            'framework/testing/offline-import-'.Str::uuid(),
        );
        $this->privateKeyPath =
            $this->directory.'/private.key';
        $this->publicKeyPath =
            $this->directory.'/public.key';

        config([
            'license.offline.format_version' => 1,
            'license.offline.encryption.private_key_path' =>
                $this->privateKeyPath,
            'license.offline.encryption.public_key_path' =>
                $this->publicKeyPath,
        ]);

        Artisan::call('license:generate-encryption-key');
    }

    protected function tearDown(): void
    {
        @unlink($this->privateKeyPath);
        @unlink($this->publicKeyPath);
        @rmdir($this->directory);

        parent::tearDown();
    }

    public function test_guest_cannot_open_offline_activation_requests(): void
    {
        $this->get(
            route('vendor.offline-activation-requests.index'),
        )->assertRedirect(route('login'));

        $this->get(
            route('vendor.offline-activation-requests.create'),
        )->assertRedirect(route('login'));
    }

    public function test_admin_can_open_import_page(): void
    {
        $this->actingAs($this->admin())
            ->get(route('vendor.offline-activation-requests.create'))
            ->assertOk()
            ->assertSee('استيراد طلب تفعيل مشفّر')
            ->assertSee(
                app(OfflineActivationCipher::class)->keyId(),
            );
    }

    public function test_admin_can_import_valid_encrypted_request_and_audit_it(): void
    {
        $admin = $this->admin();
        $product = $this->product();
        $payload = $this->payload($product->code);

        $response = $this->actingAs($admin)->post(
            route('vendor.offline-activation-requests.store'),
            [
                'activation_file' =>
                    $this->encryptedFile($payload),
            ],
        );

        $activationRequest =
            OfflineActivationRequest::query()->firstOrFail();

        $response->assertRedirect(
            route(
                'vendor.offline-activation-requests.show',
                $activationRequest,
            ),
        );

        $this->assertSame(
            OfflineActivationRequest::STATUS_PENDING,
            $activationRequest->status,
        );
        $this->assertSame(
            $payload['request_id'],
            $activationRequest->request_id,
        );
        $this->assertSame(
            $payload['installation_id'],
            $activationRequest->installation_id,
        );
        $this->assertSame(
            $payload['device_fingerprint'],
            $activationRequest->device_fingerprint,
        );
        $this->assertSame($product->id, $activationRequest->product_id);
        $this->assertSame($admin->id, $activationRequest->imported_by);

        $this->assertDatabaseHas('license_events', [
            'actor_id' => $admin->id,
            'event_type' =>
                'offline_activation_request.imported',
            'outcome' => LicenseEvent::OUTCOME_SUCCESS,
            'request_id' => $payload['request_id'],
        ]);

        $this->actingAs($admin)
            ->get(
                route(
                    'vendor.offline-activation-requests.show',
                    $activationRequest,
                ),
            )
            ->assertOk()
            ->assertSee($payload['request_id'])
            ->assertSee($payload['installation_id'])
            ->assertSee('OFFICE-SERVER-01');
    }

    public function test_tampered_request_is_rejected_and_audited(): void
    {
        $admin = $this->admin();
        $product = $this->product();
        $envelope = $this->encryptedEnvelope(
            $this->payload($product->code),
        );
        $ciphertext = $this->base64UrlDecode(
            $envelope['ciphertext'],
        );
        $ciphertext[0] = chr(ord($ciphertext[0]) ^ 1);
        $envelope['ciphertext'] =
            $this->base64UrlEncode($ciphertext);

        $this->actingAs($admin)
            ->from(
                route('vendor.offline-activation-requests.create'),
            )
            ->post(
                route('vendor.offline-activation-requests.store'),
                [
                    'activation_file' => UploadedFile::fake()
                        ->createWithContent(
                            'tampered.doreq',
                            json_encode(
                                $envelope,
                                JSON_THROW_ON_ERROR,
                            ),
                        ),
                ],
            )
            ->assertRedirect(
                route('vendor.offline-activation-requests.create'),
            )
            ->assertSessionHasErrors('activation_file');

        $this->assertDatabaseCount(
            'offline_activation_requests',
            0,
        );
        $this->assertDatabaseHas('license_events', [
            'actor_id' => $admin->id,
            'event_type' =>
                'offline_activation_request.import_failed',
            'outcome' => LicenseEvent::OUTCOME_FAILURE,
        ]);
    }

    public function test_duplicate_request_is_rejected_without_second_record(): void
    {
        $admin = $this->admin();
        $product = $this->product();
        $payload = $this->payload($product->code);

        $this->actingAs($admin)->post(
            route('vendor.offline-activation-requests.store'),
            ['activation_file' => $this->encryptedFile($payload)],
        )->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->from(
                route('vendor.offline-activation-requests.create'),
            )
            ->post(
                route('vendor.offline-activation-requests.store'),
                ['activation_file' => $this->encryptedFile($payload)],
            )
            ->assertRedirect(
                route('vendor.offline-activation-requests.create'),
            )
            ->assertSessionHasErrors('activation_file');

        $this->assertDatabaseCount(
            'offline_activation_requests',
            1,
        );
        $this->assertDatabaseHas('license_events', [
            'event_type' =>
                'offline_activation_request.duplicate',
            'outcome' => LicenseEvent::OUTCOME_FAILURE,
            'request_id' => $payload['request_id'],
        ]);
    }

    public function test_unknown_product_is_rejected_and_audited(): void
    {
        $admin = $this->admin();
        $payload = $this->payload('unknown-product');

        $this->actingAs($admin)
            ->from(
                route('vendor.offline-activation-requests.create'),
            )
            ->post(
                route('vendor.offline-activation-requests.store'),
                ['activation_file' => $this->encryptedFile($payload)],
            )
            ->assertRedirect(
                route('vendor.offline-activation-requests.create'),
            )
            ->assertSessionHasErrors('activation_file');

        $this->assertDatabaseCount(
            'offline_activation_requests',
            0,
        );
        $this->assertDatabaseHas('license_events', [
            'event_type' =>
                'offline_activation_request.product_unknown',
            'outcome' => LicenseEvent::OUTCOME_FAILURE,
            'request_id' => $payload['request_id'],
        ]);
    }

    public function test_destroy_route_is_not_registered(): void
    {
        $this->assertFalse(
            Route::has('vendor.offline-activation-requests.destroy'),
        );
    }

    private function admin(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }

    private function product(): Product
    {
        return Product::query()->create([
            'code' => 'decor-office',
            'name_ar' => 'ديكور أوفيس',
            'name_en' => 'Decor Office',
            'is_active' => true,
        ]);
    }

    private function payload(string $productCode): array
    {
        $deviceKeyPair = sodium_crypto_box_keypair();

        return [
            'schema_version' => 1,
            'request_id' => (string) Str::uuid(),
            'installation_id' => (string) Str::uuid(),
            'product_code' => $productCode,
            'deployment_mode' =>
                License::DEPLOYMENT_LOCAL_HARDWARE,
            'machine_name' => 'OFFICE-SERVER-01',
            'application_version' => '1.0.0',
            'device_fingerprint' =>
                hash('sha256', 'device-a'),
            'device_public_key' => base64_encode(
                sodium_crypto_box_publickey($deviceKeyPair),
            ),
            'generated_at' => CarbonImmutable::now('UTC')
                ->toIso8601String(),
        ];
    }

    private function encryptedFile(array $payload): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            'activation-request.doreq',
            json_encode(
                $this->encryptedEnvelope($payload),
                JSON_THROW_ON_ERROR,
            ),
        );
    }

    private function encryptedEnvelope(array $payload): array
    {
        $cipher = app(OfflineActivationCipher::class);
        $serverPublicKey = base64_decode(
            $cipher->publicKeyBase64(),
            true,
        );

        $this->assertIsString($serverPublicKey);

        return [
            'format' =>
                OfflineActivationCipher::ACTIVATION_REQUEST_FORMAT,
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
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(
            strtr(base64_encode($value), '+/', '-_'),
            '=',
        );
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
