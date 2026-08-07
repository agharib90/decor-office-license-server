<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\License;
use App\Models\LicenseEvent;
use App\Models\LicenseInstallation;
use App\Models\Module;
use App\Models\OfflineActivationRequest;
use App\Models\OfflineLicenseIssuance;
use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use App\Services\Licensing\OfflineLicenseIssuanceService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class OfflineLicenseIssuanceTest extends TestCase
{
    use RefreshDatabase;

    private string $directory;

    private string $encryptionPrivateKeyPath;

    private string $encryptionPublicKeyPath;

    private string $signingPrivateKeyPath;

    private string $signingPublicKeyPath;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->directory = storage_path(
            'framework/testing/offline-issuance-'.Str::uuid(),
        );
        $this->encryptionPrivateKeyPath =
            $this->directory.'/encryption-private.key';
        $this->encryptionPublicKeyPath =
            $this->directory.'/encryption-public.key';
        $this->signingPrivateKeyPath =
            $this->directory.'/signing-private.key';
        $this->signingPublicKeyPath =
            $this->directory.'/signing-public.key';

        config([
            'license.offline.format_version' => 1,
            'license.offline.encryption.private_key_path' => $this->encryptionPrivateKeyPath,
            'license.offline.encryption.public_key_path' => $this->encryptionPublicKeyPath,
            'license.signing.private_key_path' => $this->signingPrivateKeyPath,
            'license.signing.public_key_path' => $this->signingPublicKeyPath,
        ]);

        Artisan::call('license:generate-encryption-key');
        Artisan::call('license:generate-signing-key');
    }

    protected function tearDown(): void
    {
        foreach ([
            $this->encryptionPrivateKeyPath,
            $this->encryptionPublicKeyPath,
            $this->signingPrivateKeyPath,
            $this->signingPublicKeyPath,
        ] as $path) {
            @unlink($path);
        }

        @rmdir($this->directory);

        parent::tearDown();
    }

    public function test_guest_cannot_issue_or_download_offline_license(): void
    {
        [$license, $product] = $this->license();
        [$activationRequest] = $this->activationRequest($product);

        $this->post(
            route(
                'vendor.offline-activation-requests.issue',
                $activationRequest,
            ),
            ['license_id' => $license->id],
        )->assertRedirect(route('login'));

        $this->get(
            route(
                'vendor.offline-activation-requests.download',
                $activationRequest,
            ),
        )->assertRedirect(route('login'));
    }

    public function test_review_page_lists_only_compatible_licenses(): void
    {
        $admin = $this->admin();
        [$compatible, $product] = $this->license();
        [$activationRequest] = $this->activationRequest($product);

        [$differentProductLicense] = $this->license('OTHER');
        [$differentModeLicense] = $this->license(
            'HOSTED',
            product: $product,
            overrides: [
                'deployment_mode' => License::DEPLOYMENT_HOSTED_MANAGED,
            ],
        );

        $this->actingAs($admin)
            ->get(
                route(
                    'vendor.offline-activation-requests.show',
                    $activationRequest,
                ),
            )
            ->assertOk()
            ->assertSee($compatible->license_id)
            ->assertDontSee($differentProductLicense->license_id)
            ->assertDontSee($differentModeLicense->license_id)
            ->assertSee('إصدار ملف الرخصة');
    }

    public function test_admin_can_issue_signed_encrypted_license_and_audit_it(): void
    {
        $admin = $this->admin();
        [$license, $product, $module, $customer] =
            $this->license();
        [$activationRequest, $deviceKeyPair] =
            $this->activationRequest($product);

        $response = $this->actingAs($admin)->post(
            route(
                'vendor.offline-activation-requests.issue',
                $activationRequest,
            ),
            ['license_id' => $license->id],
        );

        $response->assertRedirect(
            route(
                'vendor.offline-activation-requests.show',
                $activationRequest,
            ),
        );

        $activationRequest->refresh();
        $installation = LicenseInstallation::query()->firstOrFail();

        $this->assertSame(
            OfflineActivationRequest::STATUS_ISSUED,
            $activationRequest->status,
        );
        $this->assertSame($license->id, $activationRequest->license_id);
        $this->assertSame(
            $installation->id,
            $activationRequest->license_installation_id,
        );
        $this->assertSame($admin->id, $activationRequest->issued_by);
        $this->assertNotNull($activationRequest->issued_at);
        $this->assertNotNull($activationRequest->license_file_sha256);
        $this->assertIsString(
            $activationRequest->issued_file_contents,
        );

        $this->assertSame(
            $activationRequest->installation_id,
            $installation->installation_id,
        );
        $this->assertSame(
            LicenseInstallation::STATUS_ACTIVE,
            $installation->status,
        );
        $this->assertSame(
            $activationRequest->device_fingerprint,
            $installation->metadata['device_fingerprint'],
        );

        $this->assertDatabaseHas('license_events', [
            'license_id' => $license->id,
            'license_installation_id' => $installation->id,
            'actor_id' => $admin->id,
            'event_type' => 'offline_license.issued',
            'outcome' => LicenseEvent::OUTCOME_SUCCESS,
            'request_id' => $activationRequest->request_id,
        ]);

        $payload = $this->decryptIssuedPackage(
            json_decode(
                $activationRequest->issued_file_contents,
                true,
                flags: JSON_THROW_ON_ERROR,
            ),
            $deviceKeyPair,
        );

        $this->assertSame($license->license_id, $payload['license_id']);
        $this->assertSame(
            $installation->installation_id,
            $payload['installation_id'],
        );
        $this->assertSame(
            $activationRequest->device_fingerprint,
            $payload['device_fingerprint'],
        );
        $this->assertSame(2, $payload['schema_version']);

        $signedLease = $payload['signed_lease'];
        $leaseClaims = $this->verifySignedDocument($signedLease);

        $this->assertSame(
            $license->license_id,
            $leaseClaims['license_id'],
        );
        $this->assertSame(
            $installation->installation_id,
            $leaseClaims['installation_id'],
        );
        $this->assertSame(1, $leaseClaims['sequence']);
        $this->assertSame('active', $leaseClaims['status']);
        $this->assertSame(
            'offline',
            $leaseClaims['authority_mode'],
        );
        $this->assertArrayNotHasKey(
            'next_check_at',
            $leaseClaims,
        );
        $this->assertDatabaseHas('license_leases', [
            'license_id' => $license->id,
            'license_installation_id' => $installation->id,
            'sequence' => 1,
            'status' => 'active',
            'is_current' => true,
        ]);
        $this->assertSame(
            1,
            $installation->fresh()->last_lease_sequence,
        );

        $signedLicense = $payload['signed_license'];
        $claims = $this->verifySignedDocument($signedLicense);

        $this->assertSame($license->license_id, $claims['license_id']);
        $this->assertSame(
            $installation->installation_id,
            $claims['installation_id'],
        );
        $this->assertSame(
            $customer->customer_code,
            $claims['customer_id'],
        );
        $this->assertSame($customer->name, $claims['customer_name']);
        $this->assertSame($license->plan->code, $claims['plan']);
        $this->assertSame([$module->code], $claims['modules']);
        $this->assertSame('active', $claims['status']);

        $this->actingAs($admin)
            ->get(
                route(
                    'vendor.offline-activation-requests.show',
                    $activationRequest,
                ),
            )
            ->assertOk()
            ->assertSee('تنزيل ملف الرخصة المشفّر')
            ->assertSee($license->license_id);
    }


    public function test_perpetual_offline_file_is_license_only(): void
    {
        $admin = $this->admin();
        [$license, $product] = $this->license(
            overrides: [
                'license_model' => License::MODEL_PERPETUAL,
                'status' => License::STATUS_ACTIVE,
                'expires_at' => null,
                'grace_ends_at' => null,
                'maintenance_expires_at' => now()->addYear(),
                'version_entitlement' => '2026.x',
            ],
        );
        [$activationRequest, $deviceKeyPair] =
            $this->activationRequest($product);

        $this->actingAs($admin)->post(
            route(
                'vendor.offline-activation-requests.issue',
                $activationRequest,
            ),
            [
                'license_id' => $license->id,
                'idempotency_key' => (string) Str::uuid(),
            ],
        )->assertSessionHasNoErrors();

        $activationRequest->refresh();
        $installation = LicenseInstallation::query()->sole();
        $payload = $this->decryptIssuedPackage(
            json_decode(
                $activationRequest->issued_file_contents,
                true,
                flags: JSON_THROW_ON_ERROR,
            ),
            $deviceKeyPair,
        );

        $this->assertSame(2, $payload['schema_version']);
        $this->assertArrayNotHasKey('signed_lease', $payload);
        $claims = $this->verifySignedDocument(
            $payload['signed_license'],
        );
        $this->assertSame(
            License::MODEL_PERPETUAL,
            $claims['license_model'],
        );
        $this->assertNull($claims['expires_at']);
        $this->assertSame(
            '2026.x',
            $claims['version_entitlement'],
        );
        $this->assertDatabaseCount('license_leases', 0);
        $this->assertSame(
            0,
            $installation->fresh()->last_lease_sequence,
        );
    }

    public function test_inactive_installation_cannot_replay_offline_authority(): void
    {
        $admin = $this->admin();
        [$license, $product] = $this->license();
        [$activationRequest] = $this->activationRequest($product);

        $this->actingAs($admin)->post(
            route(
                'vendor.offline-activation-requests.issue',
                $activationRequest,
            ),
            [
                'license_id' => $license->id,
                'idempotency_key' => (string) Str::uuid(),
            ],
        )->assertSessionHasNoErrors();

        $installation = LicenseInstallation::query()->sole();
        $installation->forceFill([
            'status' => LicenseInstallation::STATUS_REVOKED,
            'revoked_at' => now(),
        ])->save();

        try {
            app(OfflineLicenseIssuanceService::class)->issue(
                $license->fresh(),
                $installation->fresh(),
                $activationRequest->fresh(),
                $admin,
                'Attempted replay after revocation',
                (string) Str::uuid(),
            );

            $this->fail(
                'Revoked installation should not receive offline authority.',
            );
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString(
                'active installation',
                $exception->getMessage(),
            );
        }

        $this->assertDatabaseCount('offline_license_issuances', 1);
        $this->assertDatabaseCount('license_leases', 1);
    }

    public function test_installation_epoch_change_creates_new_snapshot_revision(): void
    {
        $admin = $this->admin();
        [$license, $product] = $this->license();
        [$activationRequest] = $this->activationRequest($product);

        $this->actingAs($admin)->post(
            route(
                'vendor.offline-activation-requests.issue',
                $activationRequest,
            ),
            [
                'license_id' => $license->id,
                'idempotency_key' => (string) Str::uuid(),
            ],
        )->assertSessionHasNoErrors();

        $installation = LicenseInstallation::query()->sole();
        $installation->forceFill([
            'lease_epoch' => max(
                2,
                (int) $installation->lease_epoch + 1,
            ),
        ])->save();

        $result = app(OfflineLicenseIssuanceService::class)->issue(
            $license->fresh(),
            $installation->fresh(),
            $activationRequest->fresh(),
            $admin,
            'Installation authority epoch advanced',
            (string) Str::uuid(),
        );

        $this->assertTrue($result['created']);
        $this->assertDatabaseCount('offline_license_issuances', 2);
        $this->assertDatabaseCount('license_leases', 2);
        $this->assertSame(
            2,
            OfflineLicenseIssuance::query()
                ->where('is_current', true)
                ->sole()
                ->revision,
        );
    }
    public function test_issue_rejects_license_for_another_product(): void
    {
        $admin = $this->admin();
        [$license] = $this->license('OTHER');
        [, $requestProduct] = $this->license('REQUEST');
        [$activationRequest] =
            $this->activationRequest($requestProduct);

        $this->actingAs($admin)
            ->from(
                route(
                    'vendor.offline-activation-requests.show',
                    $activationRequest,
                ),
            )
            ->post(
                route(
                    'vendor.offline-activation-requests.issue',
                    $activationRequest,
                ),
                ['license_id' => $license->id],
            )
            ->assertSessionHasErrors('license_id');

        $this->assertSame(
            OfflineActivationRequest::STATUS_PENDING,
            $activationRequest->fresh()->status,
        );
        $this->assertDatabaseCount('license_installations', 0);
    }

    public function test_issue_rejects_deployment_mode_mismatch(): void
    {
        $admin = $this->admin();
        [$license, $product] = $this->license(
            overrides: [
                'deployment_mode' => License::DEPLOYMENT_HOSTED_MANAGED,
            ],
        );
        [$activationRequest] = $this->activationRequest($product);

        $this->actingAs($admin)
            ->post(
                route(
                    'vendor.offline-activation-requests.issue',
                    $activationRequest,
                ),
                ['license_id' => $license->id],
            )
            ->assertSessionHasErrors('license_id');

        $this->assertSame(
            OfflineActivationRequest::STATUS_PENDING,
            $activationRequest->fresh()->status,
        );
    }

    public function test_issue_rejects_expired_subscription(): void
    {
        $admin = $this->admin();
        [$license, $product] = $this->license(
            overrides: [
                'expires_at' => now()->subDay(),
            ],
        );
        [$activationRequest] = $this->activationRequest($product);

        $this->actingAs($admin)
            ->post(
                route(
                    'vendor.offline-activation-requests.issue',
                    $activationRequest,
                ),
                ['license_id' => $license->id],
            )
            ->assertSessionHasErrors('license_id');

        $this->assertDatabaseCount('license_installations', 0);
    }

    public function test_same_request_cannot_be_issued_twice(): void
    {
        $admin = $this->admin();
        [$license, $product] = $this->license();
        [$activationRequest] = $this->activationRequest($product);
        $route = route(
            'vendor.offline-activation-requests.issue',
            $activationRequest,
        );

        $this->actingAs($admin)
            ->post($route, ['license_id' => $license->id])
            ->assertSessionHasNoErrors();

        $activationRequest->refresh();
        $originalHash = $activationRequest->license_file_sha256;

        $this->actingAs($admin)
            ->post($route, ['license_id' => $license->id])
            ->assertSessionHasErrors('license_id');

        $this->assertSame(
            $originalHash,
            $activationRequest->fresh()->license_file_sha256,
        );
        $this->assertDatabaseCount('license_installations', 1);
        $this->assertSame(
            1,
            LicenseEvent::query()
                ->where('event_type', 'offline_license.issued')
                ->count(),
        );
    }

    public function test_installation_cannot_be_moved_to_another_license(): void
    {
        $admin = $this->admin();
        [$targetLicense, $product] = $this->license('TARGET');
        [$otherLicense] = $this->license(
            'OTHER',
            product: $product,
        );
        [$activationRequest] = $this->activationRequest($product);

        $otherLicense->installations()->create([
            'installation_id' => $activationRequest->installation_id,
            'status' => LicenseInstallation::STATUS_ACTIVE,
            'machine_name' => 'OTHER-SERVER',
            'activated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->post(
                route(
                    'vendor.offline-activation-requests.issue',
                    $activationRequest,
                ),
                ['license_id' => $targetLicense->id],
            )
            ->assertSessionHasErrors('license_id');

        $this->assertSame(
            OfflineActivationRequest::STATUS_PENDING,
            $activationRequest->fresh()->status,
        );
    }

    public function test_issued_file_can_be_downloaded_exactly_as_stored(): void
    {
        $admin = $this->admin();
        [$license, $product] = $this->license();
        [$activationRequest] = $this->activationRequest($product);

        $this->actingAs($admin)->post(
            route(
                'vendor.offline-activation-requests.issue',
                $activationRequest,
            ),
            ['license_id' => $license->id],
        )->assertSessionHasNoErrors();

        $activationRequest->refresh();
        $expectedContents =
            $activationRequest->issued_file_contents;

        $response = $this->actingAs($admin)->get(
            route(
                'vendor.offline-activation-requests.download',
                $activationRequest,
            ),
        );

        $response->assertOk()
            ->assertHeader(
                'content-type',
                'application/json; charset=UTF-8',
            );
        $this->assertStringContainsString(
            $activationRequest->license_filename,
            (string) $response->headers->get(
                'content-disposition',
            ),
        );
        $this->assertSame(
            $expectedContents,
            $response->streamedContent(),
        );
    }

    public function test_artifact_redownload_is_exact_unlimited_and_audited(): void
    {
        $admin = $this->admin();
        [$license, $product] = $this->license();
        [$activationRequest] = $this->activationRequest($product);

        $this->actingAs($admin)->post(
            route('vendor.offline-activation-requests.issue', $activationRequest),
            ['license_id' => $license->id, 'idempotency_key' => (string) Str::uuid()],
        )->assertSessionHasNoErrors();

        $issuance = OfflineLicenseIssuance::query()->firstOrFail();
        $expected = $issuance->artifact_contents;
        $url = route('vendor.licenses.artifacts.download', [$license, $issuance]);

        $first = $this->actingAs($admin)->get($url);
        $second = $this->actingAs($admin)->get($url);

        $this->assertSame($expected, $first->streamedContent());
        $this->assertSame($expected, $second->streamedContent());
        $this->assertSame(hash('sha256', $expected), $issuance->artifact_sha256);
        $this->assertDatabaseCount('licenses', 1);
        $this->assertDatabaseCount('license_installations', 1);
        $this->assertDatabaseCount('offline_license_issuances', 1);
        $this->assertDatabaseCount('license_leases', 1);
        $this->assertSame(
            2,
            LicenseEvent::query()
                ->where('event_type', 'license_artifact_downloaded')
                ->count(),
        );
    }

    public function test_reissue_creates_only_real_immutable_revisions(): void
    {
        $admin = $this->admin();
        [$license, $product] = $this->license();
        [$activationRequest] = $this->activationRequest($product);

        $this->actingAs($admin)->post(
            route('vendor.offline-activation-requests.issue', $activationRequest),
            ['license_id' => $license->id, 'idempotency_key' => (string) Str::uuid()],
        )->assertSessionHasNoErrors();

        $revisionOne = OfflineLicenseIssuance::query()->firstOrFail();
        $expiresAt = $license->expires_at->copy();

        $this->actingAs($admin)->post(
            route('vendor.licenses.artifacts.reissue', [$license, $revisionOne]),
            [
                'reason' => 'No commercial change verification',
                'current_password' => 'password',
                'idempotency_key' => (string) Str::uuid(),
            ],
        )->assertSessionHasNoErrors();

        $this->assertDatabaseCount('offline_license_issuances', 1);

        $license->update(['max_users' => $license->max_users + 1]);

        $reissuePayload = [
            'reason' => 'Approved user entitlement increase',
            'current_password' => 'password',
            'idempotency_key' => (string) Str::uuid(),
        ];
        $reissueUrl = route(
            'vendor.licenses.artifacts.reissue',
            [$license, $revisionOne],
        );

        $this->actingAs($admin)->post($reissueUrl, $reissuePayload)
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)->post($reissueUrl, $reissuePayload)
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('offline_license_issuances', 2);
        $this->assertDatabaseCount('license_leases', 2);
        $this->assertSame(
            2,
            LicenseInstallation::query()
                ->sole()
                ->last_lease_sequence,
        );
        $this->assertSame(
            1,
            LicenseEvent::query()
                ->where('event_type', 'license_artifact_reissued')
                ->count(),
        );
        $revisionOne->refresh();
        $revisionTwo = OfflineLicenseIssuance::query()
            ->where('revision', 2)
            ->firstOrFail();

        $this->assertFalse($revisionOne->is_current);
        $this->assertTrue($revisionTwo->is_current);
        $this->assertSame($revisionOne->id, $revisionTwo->supersedes_id);
        $this->assertTrue($expiresAt->equalTo($license->fresh()->expires_at));
        $this->assertNotSame(
            $revisionOne->artifact_sha256,
            $revisionTwo->artifact_sha256,
        );

        $oldDownload = $this->actingAs($admin)->get(
            route('vendor.licenses.artifacts.download', [$license, $revisionOne]),
        );
        $this->assertSame(
            $revisionOne->artifact_contents,
            $oldDownload->streamedContent(),
        );
    }

    public function test_artifact_routes_enforce_permission_and_parent_scope(): void
    {
        $admin = $this->admin();
        [$license, $product] = $this->license();
        [$activationRequest] = $this->activationRequest($product);

        $this->actingAs($admin)->post(
            route('vendor.offline-activation-requests.issue', $activationRequest),
            ['license_id' => $license->id, 'idempotency_key' => (string) Str::uuid()],
        )->assertSessionHasNoErrors();

        $issuance = OfflineLicenseIssuance::query()->firstOrFail();
        $restricted = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
            'vendor_permissions' => [User::PERMISSION_LICENSE_VIEW],
        ]);

        $this->actingAs($restricted)->get(
            route('vendor.licenses.artifacts.download', [$license, $issuance]),
        )->assertForbidden();

        [$otherLicense] = $this->license('OTHER-SCOPE');
        $this->actingAs($admin)->get(
            route('vendor.licenses.artifacts.download', [$otherLicense, $issuance]),
        )->assertNotFound();
    }

    public function test_same_device_rebind_preserves_expiry_capacity_and_audit_chain(): void
    {
        $admin = $this->admin();
        [$license, $product] = $this->license();
        $hardware = $this->hardwareIdentity('same-device');
        [$originalRequest] = $this->activationRequest($product, [
            'hardware_identity' => $hardware,
        ]);

        $this->actingAs($admin)->post(
            route('vendor.offline-activation-requests.issue', $originalRequest),
            ['license_id' => $license->id, 'idempotency_key' => (string) Str::uuid()],
        )->assertSessionHasNoErrors();

        $oldInstallation = LicenseInstallation::query()->firstOrFail();
        $expiresAt = $license->expires_at->copy();
        $maxInstallations = $license->max_installations;
        [$recoveryRequest] = $this->activationRequest($product, [
            'request_type' => 'same_device_recovery',
            'current_license_id' => $license->license_id,
            'hardware_identity' => $hardware,
        ]);

        $rebindUrl = route(
            'vendor.offline-activation-requests.rebind',
            $recoveryRequest,
        );
        $rebindPayload = [
            'license_id' => $license->id,
            'reason' => 'Approved recovery after operating system reinstall',
            'current_password' => 'password',
            'idempotency_key' => (string) Str::uuid(),
        ];

        $this->actingAs($admin)->post($rebindUrl, $rebindPayload)
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)->post($rebindUrl, $rebindPayload)
            ->assertSessionHasNoErrors();

        $newInstallation = LicenseInstallation::query()
            ->where('installation_id', $recoveryRequest->installation_id)
            ->firstOrFail();
        $oldInstallation->refresh();
        $license->refresh();
        $recoveryRequest->refresh();

        $this->assertSame(LicenseInstallation::STATUS_REVOKED, $oldInstallation->status);
        $this->assertSame(
            'rebound_same_device',
            $oldInstallation->metadata['authority_disabled_reason'],
        );
        $this->assertSame(LicenseInstallation::STATUS_ACTIVE, $newInstallation->status);
        $this->assertSame('approved', $recoveryRequest->rebind_status);
        $this->assertTrue($expiresAt->equalTo($license->expires_at));
        $this->assertSame($maxInstallations, $license->max_installations);
        $this->assertSame(
            1,
            LicenseInstallation::query()
                ->where('license_id', $license->id)
                ->where('status', LicenseInstallation::STATUS_ACTIVE)
                ->count(),
        );
        $this->assertDatabaseCount('licenses', 1);
        $this->assertDatabaseCount('offline_license_issuances', 2);
        $this->assertDatabaseCount('license_leases', 2);
        $this->assertDatabaseHas('license_events', [
            'event_type' => 'same_device_rebind_approved',
            'license_installation_id' => $newInstallation->id,
        ]);
        $this->assertSame(
            1,
            LicenseEvent::query()
                ->where('event_type', 'same_device_rebind_approved')
                ->count(),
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

        $this->assertStringNotContainsString('same-device', $events->toJson());
    }

    public function test_different_device_recovery_requires_transfer_and_keeps_old_authority(): void
    {
        $admin = $this->admin();
        [$license, $product] = $this->license();
        [$originalRequest] = $this->activationRequest($product, [
            'hardware_identity' => $this->hardwareIdentity('old-device'),
        ]);

        $this->actingAs($admin)->post(
            route('vendor.offline-activation-requests.issue', $originalRequest),
            ['license_id' => $license->id, 'idempotency_key' => (string) Str::uuid()],
        )->assertSessionHasNoErrors();

        $oldInstallation = LicenseInstallation::query()->firstOrFail();
        [$recoveryRequest] = $this->activationRequest($product, [
            'request_type' => 'same_device_recovery',
            'current_license_id' => $license->license_id,
            'hardware_identity' => $this->hardwareIdentity('new-device'),
        ]);

        $this->actingAs($admin)->post(
            route('vendor.offline-activation-requests.rebind', $recoveryRequest),
            [
                'license_id' => $license->id,
                'reason' => 'Review hardware after replacement request',
                'current_password' => 'password',
                'idempotency_key' => (string) Str::uuid(),
            ],
        )->assertSessionHasErrors('rebind');

        $this->assertSame(
            LicenseInstallation::STATUS_ACTIVE,
            $oldInstallation->fresh()->status,
        );
        $this->assertSame('requires_transfer', $recoveryRequest->fresh()->rebind_status);
        $this->assertDatabaseCount('license_installations', 1);
        $this->assertDatabaseCount('offline_license_issuances', 1);
        $this->assertDatabaseHas('license_events', [
            'event_type' => 'same_device_rebind_rejected',
        ]);
    }

    public function test_same_device_rebind_requires_permission_and_current_password(): void
    {
        $admin = $this->admin();
        [$license, $product] = $this->license();
        $hardware = $this->hardwareIdentity('permission-device');
        [$originalRequest] = $this->activationRequest($product, [
            'hardware_identity' => $hardware,
        ]);
        $this->actingAs($admin)->post(
            route('vendor.offline-activation-requests.issue', $originalRequest),
            ['license_id' => $license->id, 'idempotency_key' => (string) Str::uuid()],
        )->assertSessionHasNoErrors();

        [$recoveryRequest] = $this->activationRequest($product, [
            'request_type' => 'same_device_recovery',
            'current_license_id' => $license->license_id,
            'hardware_identity' => $hardware,
        ]);
        $payload = [
            'license_id' => $license->id,
            'reason' => 'Verify permission and password controls',
            'current_password' => 'wrong-password',
            'idempotency_key' => (string) Str::uuid(),
        ];

        $this->actingAs($admin)->post(
            route('vendor.offline-activation-requests.rebind', $recoveryRequest),
            $payload,
        )->assertStatus(422);

        $restricted = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
            'vendor_permissions' => [
                User::PERMISSION_SAME_DEVICE_REBIND_REVIEW,
            ],
        ]);
        $payload['current_password'] = 'password';
        $payload['idempotency_key'] = (string) Str::uuid();

        $this->actingAs($restricted)->post(
            route('vendor.offline-activation-requests.rebind', $recoveryRequest),
            $payload,
        )->assertForbidden();

        $this->assertDatabaseCount('license_installations', 1);
        $this->assertNull($recoveryRequest->fresh()->rebind_status);
    }

    private function hardwareIdentity(string $seed): array
    {
        return [
            'schema_version' => 1,
            'provider' => 'host-php',
            'provider_version' => '1.0',
            'platform' => 'linux',
            'components' => [
                'product_uuid' => hash('sha256', $seed.'-product'),
                'board_serial' => hash('sha256', $seed.'-board'),
                'bios_serial' => hash('sha256', $seed.'-bios'),
                'system_disk_serial' => hash('sha256', $seed.'-disk'),
                'machine_id' => hash('sha256', $seed.'-machine'),
            ],
        ];
    }

    private function admin(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }

    private function license(
        string $suffix = 'MAIN',
        ?Product $product = null,
        array $overrides = [],
    ): array {
        $customer = Customer::query()->create([
            'customer_code' => "CUS-{$suffix}-".Str::random(5),
            'name' => "Ø¹Ù…ÙŠÙ„ {$suffix}",
            'status' => Customer::STATUS_ACTIVE,
        ]);

        $product ??= Product::query()->create([
            'code' => 'decor-office-'.strtolower($suffix),
            'name_ar' => "Ø¯ÙŠÙƒÙˆØ± Ø£ÙˆÙÙŠØ³ {$suffix}",
            'name_en' => "Decor Office {$suffix}",
            'is_active' => true,
        ]);

        $plan = Plan::query()->create([
            'product_id' => $product->id,
            'code' => 'professional-'.strtolower($suffix).'-'.Str::random(4),
            'name_ar' => 'Ø§Ù„Ø§Ø­ØªØ±Ø§ÙÙŠØ©',
            'name_en' => 'Professional',
            'default_max_users' => 10,
            'is_custom' => false,
            'is_active' => true,
        ]);

        $module = Module::query()->create([
            'product_id' => $product->id,
            'code' => 'projects-'.strtolower($suffix).'-'.Str::random(4),
            'name_ar' => 'Ø§Ù„Ù…Ø´Ø±ÙˆØ¹Ø§Øª',
            'name_en' => 'Projects',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $plan->modules()->sync([$module->id]);

        $license = License::query()->create(array_merge([
            'license_id' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'plan_id' => $plan->id,
            'license_model' => License::MODEL_SUBSCRIPTION,
            'deployment_mode' => License::DEPLOYMENT_LOCAL_HARDWARE,
            'status' => License::STATUS_ACTIVE,
            'max_users' => 10,
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addYear(),
        ], $overrides));
        $license->modules()->sync([$module->id]);

        return [$license, $product, $module, $customer];
    }

    private function activationRequest(
        Product $product,
        array $payloadOverrides = [],
    ): array {
        $deviceKeyPair = sodium_crypto_box_keypair();
        $requestId = (string) Str::uuid();
        $installationId = (string) Str::uuid();
        $devicePublicKey = base64_encode(
            sodium_crypto_box_publickey($deviceKeyPair),
        );
        $payload = [
            'schema_version' => 1,
            'request_id' => $requestId,
            'installation_id' => $installationId,
            'product_code' => $product->code,
            'deployment_mode' => License::DEPLOYMENT_LOCAL_HARDWARE,
            'machine_name' => 'OFFICE-SERVER-01',
            'application_version' => '1.0.0',
            'device_fingerprint' => hash('sha256', 'device-'.$requestId),
            'device_public_key' => $devicePublicKey,
            'generated_at' => CarbonImmutable::now('UTC')
                ->toIso8601String(),
        ];

        $payload = array_replace_recursive($payload, $payloadOverrides);

        $activationRequest =
            OfflineActivationRequest::query()->create([
                'request_id' => $requestId,
                'installation_id' => $installationId,
                'product_id' => $product->id,
                'imported_by' => null,
                'status' => OfflineActivationRequest::STATUS_PENDING,
                'deployment_mode' => License::DEPLOYMENT_LOCAL_HARDWARE,
                'machine_name' => 'OFFICE-SERVER-01',
                'application_version' => '1.0.0',
                'device_fingerprint' => $payload['device_fingerprint'],
                'device_public_key' => $devicePublicKey,
                'file_sha256' => hash('sha256', $requestId),
                'generated_at' => now(),
                'imported_at' => now(),
                'payload' => $payload,
            ]);

        return [$activationRequest, $deviceKeyPair];
    }

    private function decryptIssuedPackage(
        array $envelope,
        string $deviceKeyPair,
    ): array {
        $ciphertext = $this->base64UrlDecode(
            (string) $envelope['ciphertext'],
        );
        $plaintext = sodium_crypto_box_seal_open(
            $ciphertext,
            $deviceKeyPair,
        );

        $this->assertIsString($plaintext);

        return json_decode(
            $plaintext,
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }

    private function verifySignedDocument(
        array $signedLicense,
    ): array {
        $publicKey = base64_decode(
            trim((string) file_get_contents(
                $this->signingPublicKeyPath,
            )),
            true,
        );
        $signature = base64_decode(
            (string) $signedLicense['signature'],
            true,
        );
        $signedContent = [
            'schema_version' => $signedLicense['schema_version'],
        ];

        if (array_key_exists('key_id', $signedLicense)) {
            $signedContent['key_id'] = $signedLicense['key_id'];
        }

        $signedContent['payload'] = $signedLicense['payload'];

        $this->assertIsString($publicKey);
        $this->assertIsString($signature);
        $this->assertTrue(
            sodium_crypto_sign_verify_detached(
                $signature,
                $this->canonicalJson($signedContent),
                $publicKey,
            ),
        );

        return $signedLicense['payload'];
    }

    private function canonicalJson(mixed $value): string
    {
        return json_encode(
            $this->normalizeCanonical($value),
            JSON_UNESCAPED_SLASHES
                | JSON_UNESCAPED_UNICODE
                | JSON_PRESERVE_ZERO_FRACTION
                | JSON_THROW_ON_ERROR,
        );
    }

    private function normalizeCanonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(
                fn (mixed $item): mixed => $this->normalizeCanonical($item),
                $value,
            );
        }

        ksort($value, SORT_STRING);

        foreach ($value as $key => $item) {
            $value[$key] = $this->normalizeCanonical($item);
        }

        return $value;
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
