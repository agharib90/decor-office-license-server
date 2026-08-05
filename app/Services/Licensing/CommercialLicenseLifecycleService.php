<?php

namespace App\Services\Licensing;

use App\Exceptions\CommercialLicenseException;
use App\Models\CommercialLicenseLease;
use App\Models\Customer;
use App\Models\License;
use App\Models\LicenseEvent;
use App\Models\LicenseInstallation;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CommercialLicenseLifecycleService
{
    public function __construct(
        private readonly DeviceCredentialService $credentials,
        private readonly DeviceAuthenticationService $authentication,
        private readonly LicenseIdempotencyService $idempotency,
        private readonly LeaseIssuanceService $leases,
        private readonly CommercialLicenseDocumentService $documents,
    ) {}

    /**
     * @param  array<string,mixed>  $data
     * @return array{status:int,body:array<string,mixed>,replayed:bool}
     */
    public function activate(Request $request, array $data): array
    {
        return DB::transaction(function () use ($request, $data): array {
            $requestHash = $this->idempotency->requestHash(
                $request->getContent(),
            );
            $license = License::query()
                ->with(['customer', 'product', 'plan', 'modules'])
                ->where('license_id', $data['license_id'])
                ->lockForUpdate()
                ->first();

            if ($license === null) {
                throw new CommercialLicenseException(
                    'LICENSE_NOT_FOUND',
                    'The license could not be found.',
                    404,
                );
            }

            $idempotency = $this->idempotency->claim(
                $data['request_id'],
                'activate',
                $requestHash,
                $license,
            );

            if ($this->idempotency->isReplay($idempotency)) {
                return $this->replay($idempotency);
            }

            $this->assertActivationAllowed($license, $data['product_code']);

            $installation = LicenseInstallation::query()
                ->where('installation_id', $data['installation_id'])
                ->lockForUpdate()
                ->first();

            if (
                $installation !== null
                && $installation->license_id !== $license->id
            ) {
                throw new CommercialLicenseException(
                    'INSTALLATION_CONFLICT',
                    'The installation is bound to another license.',
                    409,
                );
            }

            if (
                $installation !== null
                && in_array($installation->status, [
                    LicenseInstallation::STATUS_REVOKED,
                    LicenseInstallation::STATUS_TRANSFERRED,
                ], true)
            ) {
                throw new CommercialLicenseException(
                    'INSTALLATION_UNAVAILABLE',
                    'The installation is not eligible for activation.',
                    403,
                );
            }

            if (
                $installation !== null
                && $installation->status === LicenseInstallation::STATUS_ACTIVE
                && $installation->credentials()
                    ->where('credential_status', 'active')
                    ->exists()
            ) {
                throw new CommercialLicenseException(
                    'INSTALLATION_ALREADY_ACTIVE',
                    'The installation is already active.',
                    409,
                );
            }

            if ($installation === null) {
                $activeCount = $license->installations()
                    ->where('status', LicenseInstallation::STATUS_ACTIVE)
                    ->count();

                if ($activeCount >= max(1, (int) $license->max_installations)) {
                    throw new CommercialLicenseException(
                        'INSTALLATION_CAPACITY_EXCEEDED',
                        'The license installation capacity has been reached.',
                        409,
                    );
                }

                $installation = $license->installations()->create([
                    'installation_id' => $data['installation_id'],
                    'status' => LicenseInstallation::STATUS_ACTIVE,
                    'lease_epoch' => 1,
                    'last_lease_sequence' => 0,
                    'machine_name' => $data['machine_name'],
                    'application_version' => $data['application_version'],
                    'device_fingerprint' => $data['device_fingerprint'],
                    'device_public_key' => $data['device_public_key'],
                    'device_key_id' => $data['device_key_id'],
                    'activated_at' => now(),
                    'first_seen_at' => now(),
                    'last_seen_at' => now(),
                    'last_ip_address' => $request->ip(),
                ]);
            } else {
                $activeCount = $license->installations()
                    ->where('status', LicenseInstallation::STATUS_ACTIVE)
                    ->whereKeyNot($installation->id)
                    ->count();

                if ($activeCount >= max(1, (int) $license->max_installations)) {
                    throw new CommercialLicenseException(
                        'INSTALLATION_CAPACITY_EXCEEDED',
                        'The license installation capacity has been reached.',
                        409,
                    );
                }

                $installation->forceFill([
                    'status' => LicenseInstallation::STATUS_ACTIVE,
                    'lease_epoch' => max(1, $installation->lease_epoch + 1),
                    'last_lease_sequence' => 0,
                    'machine_name' => $data['machine_name'],
                    'application_version' => $data['application_version'],
                    'device_fingerprint' => $data['device_fingerprint'],
                    'device_public_key' => $data['device_public_key'],
                    'device_key_id' => $data['device_key_id'],
                    'last_seen_at' => now(),
                    'last_ip_address' => $request->ip(),
                    'revoked_at' => null,
                ])->save();
                $this->credentials->revokeActive($installation);
                $this->leases->revokeCurrent($installation);
            }

            $issuedAt = CarbonImmutable::now('UTC');
            $credential = $this->credentials->issue(
                $installation,
                $data['device_public_key'],
                $data['device_fingerprint'],
                $data['device_key_id'],
            );
            $document = $this->documents->issue(
                $license,
                $installation,
                $issuedAt,
            );
            $lease = $this->leases->issue(
                $license,
                $installation,
                $data['request_id'],
                $requestHash,
                $issuedAt,
            );
            $body = [
                'success' => true,
                'request_id' => $data['request_id'],
                'server_time' => $issuedAt->toIso8601String(),
                'installation_id' => $installation->installation_id,
                'device_credential' => $credential['delivery'],
                'license_document' => $document,
                'lease' => $lease['envelope'],
            ];

            $this->audit(
                'v2.activation.succeeded',
                $request,
                $data['request_id'],
                $license,
                $installation,
                [
                    'credential_id' => $credential['credential']->credential_id,
                    'lease_id' => $lease['lease']->lease_id,
                    'lease_epoch' => $lease['lease']->epoch,
                    'lease_sequence' => $lease['lease']->sequence,
                ],
            );
            $this->idempotency->complete(
                $idempotency,
                200,
                $body,
                $license,
                $installation,
            );

            return ['status' => 200, 'body' => $body, 'replayed' => false];
        }, 3);
    }

    /**
     * @param  array<string,mixed>  $data
     * @return array{status:int,body:array<string,mixed>,replayed:bool}
     */
    public function heartbeat(Request $request, array $data): array
    {
        return DB::transaction(function () use ($request, $data): array {
            $requestHash = $this->idempotency->requestHash(
                $request->getContent(),
            );
            $idempotency = $this->idempotency->claim(
                $data['request_id'],
                'heartbeat',
                $requestHash,
            );

            if ($this->idempotency->isReplay($idempotency)) {
                return $this->replay($idempotency);
            }

            $credential = $this->authentication->authenticate(
                $request,
                $data,
                true,
            );
            $installation = LicenseInstallation::query()
                ->whereKey($credential->license_installation_id)
                ->lockForUpdate()
                ->firstOrFail();
            $license = License::query()
                ->with(['customer', 'product', 'plan', 'modules'])
                ->whereKey($installation->license_id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertHeartbeatState($license, $installation, $data);

            $installation->forceFill([
                'machine_name' => $data['machine_name'],
                'application_version' => $data['application_version'],
                'last_seen_at' => now(),
                'last_ip_address' => $request->ip(),
            ])->save();
            $issuedAt = CarbonImmutable::now('UTC');
            $document = $this->documents->issue(
                $license,
                $installation,
                $issuedAt,
            );
            $lease = $this->leases->issue(
                $license,
                $installation,
                $data['request_id'],
                $requestHash,
                $issuedAt,
            );
            $body = [
                'success' => true,
                'request_id' => $data['request_id'],
                'server_time' => $issuedAt->toIso8601String(),
                'lease' => $lease['envelope'],
                'license_document' => $document,
            ];

            $this->audit(
                'v2.heartbeat.succeeded',
                $request,
                $data['request_id'],
                $license,
                $installation,
                [
                    'credential_id' => $credential->credential_id,
                    'lease_id' => $lease['lease']->lease_id,
                    'lease_epoch' => $lease['lease']->epoch,
                    'lease_sequence' => $lease['lease']->sequence,
                    'lease_status' => $lease['lease']->status,
                ],
            );
            $this->idempotency->complete(
                $idempotency,
                200,
                $body,
                $license,
                $installation,
            );

            return ['status' => 200, 'body' => $body, 'replayed' => false];
        }, 3);
    }

    /**
     * @param  array<string,mixed>  $data
     * @return array{status:int,body:array<string,mixed>,replayed:bool}
     */
    public function deactivate(Request $request, array $data): array
    {
        return DB::transaction(function () use ($request, $data): array {
            $requestHash = $this->idempotency->requestHash(
                $request->getContent(),
            );
            $idempotency = $this->idempotency->claim(
                $data['request_id'],
                'deactivate',
                $requestHash,
            );

            if ($this->idempotency->isReplay($idempotency)) {
                return $this->replay($idempotency);
            }

            $credential = $this->authentication->authenticate(
                $request,
                $data,
                true,
            );
            $installation = LicenseInstallation::query()
                ->whereKey($credential->license_installation_id)
                ->lockForUpdate()
                ->firstOrFail();
            $license = License::query()
                ->whereKey($installation->license_id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertLeaseCheckpoint($installation, $data);
            $at = CarbonImmutable::now('UTC');
            $this->credentials->revokeActive($installation, $at);
            $this->leases->revokeCurrent($installation, $at);
            $installation->forceFill([
                'status' => LicenseInstallation::STATUS_DISABLED,
                'lease_epoch' => max(1, $installation->lease_epoch + 1),
                'last_lease_sequence' => 0,
                'last_seen_at' => $at,
                'last_ip_address' => $request->ip(),
                'metadata' => array_merge(
                    $installation->metadata ?? [],
                    ['v2_deactivation' => [
                        'reason' => $data['reason'],
                        'deactivated_at' => $at->toIso8601String(),
                    ]],
                ),
            ])->save();
            $body = [
                'success' => true,
                'request_id' => $data['request_id'],
                'server_time' => $at->toIso8601String(),
                'installation_id' => $installation->installation_id,
                'status' => LicenseInstallation::STATUS_DISABLED,
                'deactivated' => true,
            ];

            $this->audit(
                'v2.deactivation.succeeded',
                $request,
                $data['request_id'],
                $license,
                $installation,
                ['reason' => $data['reason']],
            );
            $this->idempotency->complete(
                $idempotency,
                200,
                $body,
                $license,
                $installation,
            );

            return ['status' => 200, 'body' => $body, 'replayed' => false];
        }, 3);
    }

    /** @param array<string,mixed> $data */
    private function assertHeartbeatState(
        License $license,
        LicenseInstallation $installation,
        array $data,
    ): void {
        if (! hash_equals($license->license_id, $data['license_id'])) {
            throw new CommercialLicenseException(
                'LICENSE_MISMATCH',
                'The license does not match the installation.',
                403,
            );
        }

        if ($installation->status !== LicenseInstallation::STATUS_ACTIVE) {
            throw new CommercialLicenseException(
                'INSTALLATION_UNAVAILABLE',
                'The installation is not active.',
                403,
            );
        }

        $this->assertLeaseCheckpoint($installation, $data);
    }

    /** @param array<string,mixed> $data */
    private function assertLeaseCheckpoint(
        LicenseInstallation $installation,
        array $data,
    ): void {
        if ((int) $data['current_lease_epoch'] !== $installation->lease_epoch) {
            throw new CommercialLicenseException(
                'LEASE_EPOCH_STALE',
                'The supplied lease epoch is stale.',
                409,
                fields: [
                    'current_lease_epoch' => [
                        "Expected epoch {$installation->lease_epoch}.",
                    ],
                ],
            );
        }

        if (
            (int) $data['current_lease_sequence']
            !== $installation->last_lease_sequence
        ) {
            throw new CommercialLicenseException(
                'LEASE_SEQUENCE_STALE',
                'The supplied lease sequence is stale.',
                409,
                fields: [
                    'current_lease_sequence' => [
                        "Expected sequence {$installation->last_lease_sequence}.",
                    ],
                ],
            );
        }

        $currentLease = CommercialLicenseLease::query()
            ->where('license_installation_id', $installation->id)
            ->where('is_current', true)
            ->lockForUpdate()
            ->first();

        if (
            $currentLease === null
            || ! is_string($data['current_lease_id'] ?? null)
            || ! hash_equals(
                $currentLease->lease_id,
                $data['current_lease_id'],
            )
        ) {
            throw new CommercialLicenseException(
                'LEASE_ID_STALE',
                'The supplied lease ID is stale.',
                409,
            );
        }
    }

    private function assertActivationAllowed(
        License $license,
        string $productCode,
    ): void {
        if ($license->customer?->status !== Customer::STATUS_ACTIVE) {
            throw new CommercialLicenseException(
                'CUSTOMER_SUSPENDED',
                'The customer account is not active.',
                403,
            );
        }

        if (! $license->product?->is_active) {
            throw new CommercialLicenseException(
                'PRODUCT_INACTIVE',
                'The product is not active.',
                403,
            );
        }

        if (! hash_equals(strtolower($license->product->code), $productCode)) {
            throw new CommercialLicenseException(
                'PRODUCT_MISMATCH',
                'The license does not belong to this product.',
                403,
            );
        }

        if ($license->starts_at->isFuture()) {
            throw new CommercialLicenseException(
                'LICENSE_NOT_STARTED',
                'The license validity period has not started.',
                403,
            );
        }

        if ($license->expires_at !== null && $license->expires_at->isPast()) {
            throw new CommercialLicenseException(
                'LICENSE_EXPIRED',
                'The license has expired.',
                403,
            );
        }

        if (! in_array($license->status, [
            License::STATUS_TRIAL,
            License::STATUS_ACTIVE,
            License::STATUS_GRACE,
            License::STATUS_READ_ONLY,
        ], true)) {
            throw new CommercialLicenseException(
                $license->status === License::STATUS_SUSPENDED
                    ? 'LICENSE_SUSPENDED'
                    : 'LICENSE_UNAVAILABLE',
                'The license is not available for activation.',
                403,
            );
        }
    }

    /** @return array{status:int,body:array<string,mixed>,replayed:bool} */
    private function replay($request): array
    {
        return [
            'status' => $request->response_status,
            'body' => $request->response_envelope,
            'replayed' => true,
        ];
    }

    /** @param array<string,mixed> $context */
    private function audit(
        string $eventType,
        Request $request,
        string $requestId,
        License $license,
        LicenseInstallation $installation,
        array $context,
    ): void {
        LicenseEvent::query()->create([
            'customer_id' => $license->customer_id,
            'license_id' => $license->id,
            'license_installation_id' => $installation->id,
            'actor_id' => null,
            'event_type' => $eventType,
            'outcome' => LicenseEvent::OUTCOME_SUCCESS,
            'source' => LicenseEvent::SOURCE_API,
            'request_id' => $requestId,
            'ip_address' => $request->ip(),
            'message' => $eventType,
            'context' => $context,
            'occurred_at' => now(),
        ]);
    }
}
