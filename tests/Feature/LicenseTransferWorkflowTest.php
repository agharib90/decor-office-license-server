<?php

namespace Tests\Feature;

use App\Exceptions\CommercialLicenseException;
use App\Models\Customer;
use App\Models\License;
use App\Models\LicenseDeviceCredential;
use App\Models\LicenseInstallation;
use App\Models\LicenseTransferRequest;
use App\Models\Module;
use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use App\Services\Licensing\DeviceCredentialService;
use App\Services\Licensing\LeaseIssuanceService;
use App\Services\Licensing\LicenseTransferService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class LicenseTransferWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private License $license;

    private LicenseInstallation $old;

    private User $operator;

    private string $signingDirectory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signingDirectory = storage_path('framework/testing/transfer-'.Str::uuid());
        mkdir($this->signingDirectory, 0700, true);
        $pair = sodium_crypto_sign_keypair();
        file_put_contents($this->signingDirectory.'/private.key', base64_encode(sodium_crypto_sign_secretkey($pair)));
        file_put_contents($this->signingDirectory.'/public.key', base64_encode(sodium_crypto_sign_publickey($pair)));
        config([
            'license.signing.private_key_path' => $this->signingDirectory.'/private.key',
            'license.signing.public_key_path' => $this->signingDirectory.'/public.key',
        ]);
        [$this->license, $this->old] = $this->authority();
        $this->operator = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
            'is_active' => true,
            'password' => 'transfer-password',
        ]);
        $oldPair = sodium_crypto_box_keypair();
        $public = sodium_crypto_box_publickey($oldPair);
        $this->old->update([
            'device_public_key' => base64_encode($public),
            'device_key_id' => 'installation:'.substr(hash('sha256', $public), 0, 24),
            'device_fingerprint' => hash('sha256', 'old-device'),
        ]);
        app(DeviceCredentialService::class)->issue(
            $this->old,
            $this->old->device_public_key,
            $this->old->device_fingerprint,
            $this->old->device_key_id,
        );
        app(LeaseIssuanceService::class)->issue(
            $this->license,
            $this->old,
            (string) Str::uuid(),
            hash('sha256', 'old-lease'),
        );
    }

    protected function tearDown(): void
    {
        @unlink($this->signingDirectory.'/private.key');
        @unlink($this->signingDirectory.'/public.key');
        @rmdir($this->signingDirectory);
        parent::tearDown();
    }

    public function test_duplicate_request_is_idempotent_and_device_b_stays_unlicensed(): void
    {
        $data = $this->requestData();
        $first = app(LicenseTransferService::class)->request($data);
        $second = app(LicenseTransferService::class)->request($data);

        $this->assertSame($first['transfer_id'], $second['transfer_id']);
        $this->assertSame($first['claim_token'], $second['claim_token']);
        $this->assertTrue($second['replayed']);
        $this->assertDatabaseCount('license_transfer_requests', 1);
        $new = LicenseInstallation::query()->where('installation_id', $data['new_installation_id'])->sole();
        $this->assertSame(LicenseInstallation::STATUS_DISABLED, $new->status);
        $this->assertFalse($new->credentials()->exists());
        $this->assertFalse($new->commercialLeases()->exists());

        $changed = $data;
        $changed['reason'] = 'changed-body';
        $this->expectException(CommercialLicenseException::class);
        app(LicenseTransferService::class)->request($changed);
    }

    public function test_approval_is_atomic_idempotent_and_moves_authority(): void
    {
        $requested = app(LicenseTransferService::class)->request($this->requestData());
        $transfer = LicenseTransferRequest::query()->where('transfer_id', $requested['transfer_id'])->sole();
        $result = app(LicenseTransferService::class)->approve(
            $transfer,
            $this->operator,
            'transfer-password',
        );
        $replayed = app(LicenseTransferService::class)->approve(
            $transfer,
            $this->operator,
            'transfer-password',
        );

        $this->assertSame($result['lease']['payload']['lease_id'], $replayed['lease']['payload']['lease_id']);
        $this->assertSame(1, $result['lease']['payload']['sequence']);
        $this->assertGreaterThan(1, $result['lease']['payload']['epoch']);
        $this->assertSame(LicenseInstallation::STATUS_TRANSFERRED, $this->old->fresh()->status);
        $this->assertSame(
            LicenseDeviceCredential::STATUS_REVOKED,
            $this->old->credentials()->sole()->credential_status,
        );
        $new = $transfer->newInstallation()->firstOrFail();
        $this->assertSame(LicenseInstallation::STATUS_ACTIVE, $new->status);
        $this->assertTrue($new->credentials()->where('credential_status', 'active')->exists());
        $this->assertTrue($new->commercialLeases()->where('is_current', true)->exists());
        $this->assertSame('completed', $transfer->fresh()->status);
    }

    public function test_issuance_failure_rolls_back_old_and_new_transitions(): void
    {
        $requested = app(LicenseTransferService::class)->request($this->requestData());
        $transfer = LicenseTransferRequest::query()->where('transfer_id', $requested['transfer_id'])->sole();
        config(['license.signing.private_key_path' => $this->signingDirectory.'/missing.key']);

        try {
            app(LicenseTransferService::class)->approve($transfer, $this->operator, 'transfer-password');
            $this->fail('Expected signing failure.');
        } catch (RuntimeException) {
            $this->assertSame(LicenseInstallation::STATUS_ACTIVE, $this->old->fresh()->status);
            $this->assertSame('identity_verified', $transfer->fresh()->status);
            $this->assertSame(
                LicenseInstallation::STATUS_DISABLED,
                $transfer->newInstallation()->firstOrFail()->status,
            );
            $this->assertTrue($this->old->credentials()->where('credential_status', 'active')->exists());
        }
    }

    public function test_rejected_expired_and_unauthorized_transfers_cannot_issue(): void
    {
        $requested = app(LicenseTransferService::class)->request($this->requestData());
        $transfer = LicenseTransferRequest::query()->where('transfer_id', $requested['transfer_id'])->sole();
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
            'vendor_permissions' => [],
        ]);
        $this->actingAs($admin)->get(route('vendor.transfers.show', $transfer))->assertForbidden();

        app(LicenseTransferService::class)->reject($transfer, $this->operator, 'transfer-password', 'not verified');
        $this->assertSame('rejected', $transfer->fresh()->status);
        $this->expectException(CommercialLicenseException::class);
        app(LicenseTransferService::class)->approve($transfer, $this->operator, 'transfer-password');
    }

    public function test_perpetual_transfer_requires_remote_recall_warning_acknowledgement(): void
    {
        $this->license->update(['license_model' => License::MODEL_PERPETUAL]);
        $requested = app(LicenseTransferService::class)->request($this->requestData());
        $transfer = LicenseTransferRequest::query()->where('transfer_id', $requested['transfer_id'])->sole();

        try {
            app(LicenseTransferService::class)->approve($transfer, $this->operator, 'transfer-password');
            $this->fail('Expected offline limitation acknowledgement.');
        } catch (CommercialLicenseException $exception) {
            $this->assertSame('OFFLINE_REVOCATION_ACKNOWLEDGEMENT_REQUIRED', $exception->errorCode);
        }

        $result = app(LicenseTransferService::class)->approve(
            $transfer,
            $this->operator,
            'transfer-password',
            ['acknowledge_offline_limitation' => true],
        );
        $this->assertSame(
            'future_reissue_blocked_old_artifact_not_remotely_recallable',
            $result['offline_revocation_policy'],
        );
    }

    private function requestData(): array
    {
        $pair = sodium_crypto_box_keypair();
        $public = sodium_crypto_box_publickey($pair);

        return [
            'schema_version' => 2,
            'request_id' => (string) Str::uuid(),
            'idempotency_key' => (string) Str::uuid(),
            'license_id' => $this->license->license_id,
            'old_installation_id' => $this->old->installation_id,
            'new_installation_id' => (string) Str::uuid(),
            'device_public_key' => base64_encode($public),
            'device_key_id' => 'installation:'.substr(hash('sha256', $public), 0, 24),
            'device_fingerprint' => hash('sha256', 'new-device'),
            'application_version' => '2.0.0',
            'machine_name' => 'DEVICE-B',
            'reason' => 'device-replacement-restore',
            'evidence' => [
                'restore_id' => (string) Str::uuid(),
                'restore_journal_hash' => hash('sha256', 'synthetic-journal'),
                'backup_origin' => [],
            ],
        ];
    }

    /** @return array{License,LicenseInstallation} */
    private function authority(): array
    {
        $customer = Customer::query()->create(['customer_code' => 'CUS-TRANSFER', 'name' => 'Transfer Customer', 'status' => Customer::STATUS_ACTIVE]);
        $product = Product::query()->create(['code' => 'decor-office', 'name_ar' => 'Decor Office', 'name_en' => 'Decor Office', 'is_active' => true]);
        $plan = Plan::query()->create(['product_id' => $product->id, 'code' => 'business', 'name_ar' => 'Business', 'name_en' => 'Business', 'default_max_users' => 10, 'is_custom' => false, 'is_active' => true]);
        $module = Module::query()->create(['product_id' => $product->id, 'code' => 'projects', 'name_ar' => 'Projects', 'sort_order' => 1, 'is_active' => true]);
        $plan->modules()->sync([$module->id]);
        $license = License::query()->create([
            'license_id' => (string) Str::uuid(), 'customer_id' => $customer->id,
            'product_id' => $product->id, 'plan_id' => $plan->id,
            'license_model' => License::MODEL_SUBSCRIPTION, 'status' => License::STATUS_ACTIVE,
            'max_users' => 10, 'max_installations' => 1,
            'starts_at' => now()->subDay(), 'expires_at' => now()->addYear(),
        ]);
        $license->modules()->sync([$module->id]);
        $old = $license->installations()->create([
            'installation_id' => (string) Str::uuid(), 'status' => LicenseInstallation::STATUS_ACTIVE,
            'lease_epoch' => 1, 'last_lease_sequence' => 0, 'activated_at' => now(),
        ]);

        return [$license, $old];
    }
}
