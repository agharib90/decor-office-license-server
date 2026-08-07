<?php

namespace App\Services\Licensing;

use App\Models\License;
use App\Models\LicenseEvent;
use App\Models\LicenseInstallation;
use App\Models\OfflineActivationRequest;
use App\Models\OfflineLicenseIssuance;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class OfflineLicenseIssuanceService
{
    public function __construct(
        private readonly OfflineLicenseIssuer $issuer,
        private readonly CanonicalJson $canonicalJson,
        private readonly LicenseAuthorityRevisionService $revisions,
        private readonly LeaseIssuanceService $leases,
    ) {}

    /**
     * @return array{issuance:OfflineLicenseIssuance,created:bool}
     */
    public function issue(
        License $license,
        LicenseInstallation $installation,
        OfflineActivationRequest $activationRequest,
        ?User $actor,
        string $reason,
        string $idempotencyKey,
    ): array {
        if (! Str::isUuid($idempotencyKey)) {
            throw new RuntimeException('A valid issuance idempotency key is required.');
        }

        $writtenPath = null;

        try {
            return DB::transaction(function () use (
                $license,
                $installation,
                $activationRequest,
                $actor,
                $reason,
                $idempotencyKey,
                &$writtenPath,
            ): array {
                $existing = OfflineLicenseIssuance::query()
                    ->where('idempotency_key', $idempotencyKey)
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    if (
                        $existing->license_id !== $license->id
                        || $existing->license_installation_id !== $installation->id
                    ) {
                        throw new RuntimeException(
                            'The issuance idempotency key is already bound to another authority.',
                        );
                    }

                    return ['issuance' => $existing, 'created' => false];
                }

                $lockedLicense = License::query()
                    ->with(['customer', 'product', 'plan', 'modules'])
                    ->whereKey($license->id)
                    ->lockForUpdate()
                    ->firstOrFail();
                $lockedInstallation = LicenseInstallation::query()
                    ->whereKey($installation->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (
                    $lockedInstallation->status
                        !== LicenseInstallation::STATUS_ACTIVE
                    || $lockedInstallation->revoked_at !== null
                ) {
                    throw new RuntimeException(
                        'Offline authority can only be issued for an active installation.',
                    );
                }

                $lockedRequest = OfflineActivationRequest::query()
                    ->whereKey($activationRequest->id)
                    ->lockForUpdate()
                    ->firstOrFail();
                $current = OfflineLicenseIssuance::query()
                    ->where('license_installation_id', $lockedInstallation->id)
                    ->where('is_current', true)
                    ->lockForUpdate()
                    ->first();

                $snapshot = $this->snapshot(
                    $lockedLicense,
                    $lockedInstallation,
                    $lockedRequest,
                );
                $snapshotHash = hash(
                    'sha256',
                    $this->canonicalJson->encode($snapshot),
                );

                if (
                    $current !== null
                    && hash_equals($current->snapshot_sha256, $snapshotHash)
                ) {
                    $lockedRequest->update([
                        'status' => OfflineActivationRequest::STATUS_ISSUED,
                        'license_id' => $lockedLicense->id,
                        'license_installation_id' => $lockedInstallation->id,
                        'issued_by' => $actor?->id,
                        'issued_at' => $current->issued_at,
                        'license_filename' => $current->filename,
                        'license_file_sha256' => $current->artifact_sha256,
                        'issued_file_contents' => $current->artifact_contents,
                    ]);

                    return ['issuance' => $current, 'created' => false];
                }

                $revision = $this->revisions->next(
                    $lockedInstallation,
                );
                $signedLease = null;

                if (
                    $lockedLicense->license_model
                        !== License::MODEL_PERPETUAL
                ) {
                    $leaseAuthority = $this->leases->issueOffline(
                        $lockedLicense,
                        $lockedInstallation,
                        $idempotencyKey,
                        $snapshotHash,
                    );
                    $signedLease = $leaseAuthority['envelope'];
                }

                $package = $this->issuer->issue(
                    $lockedLicense,
                    $lockedInstallation,
                    $lockedRequest,
                    $revision,
                    $signedLease,
                );
                $issuedAt = now();
                $issuanceUuid = (string) Str::uuid();
                $directory = trim(
                    (string) config(
                        'license.artifacts.directory',
                        'offline-license-artifacts',
                    ),
                    '/',
                );
                $writtenPath = sprintf(
                    '%s/%s/%s.dolic',
                    $directory,
                    $lockedInstallation->installation_id,
                    $issuanceUuid,
                );

                if (! Storage::disk('local')->put($writtenPath, $package['contents'])) {
                    throw new RuntimeException(
                        'Could not persist the license artifact in private storage.',
                    );
                }

                if ($current !== null) {
                    $current->update([
                        'is_current' => false,
                        'status' => OfflineLicenseIssuance::STATUS_SUPERSEDED,
                    ]);
                }

                $hardware = $lockedRequest->payload['hardware_identity'] ?? null;
                $issuance = OfflineLicenseIssuance::query()->create([
                    'issuance_uuid' => $issuanceUuid,
                    'license_id' => $lockedLicense->id,
                    'license_installation_id' => $lockedInstallation->id,
                    'offline_activation_request_id' => $lockedRequest->id,
                    'revision' => $revision,
                    'is_current' => true,
                    'status' => OfflineLicenseIssuance::STATUS_CURRENT,
                    'filename' => $package['filename'],
                    'artifact_path' => $writtenPath,
                    'artifact_contents' => $package['contents'],
                    'artifact_sha256' => $package['sha256'],
                    'payload_sha256' => hash(
                        'sha256',
                        $this->canonicalJson->encode($package['claims']),
                    ),
                    'snapshot_sha256' => $snapshotHash,
                    'license_snapshot_json' => $snapshot,
                    'hardware_identity_snapshot_json' => is_array($hardware) ? $hardware : null,
                    'signing_key_id' => $package['signing_key_id'],
                    'issued_by' => $actor?->id,
                    'issued_at' => $issuedAt,
                    'issue_reason' => trim($reason),
                    'supersedes_id' => $current?->id,
                    'idempotency_key' => $idempotencyKey,
                ]);

                $lockedRequest->update([
                    'status' => OfflineActivationRequest::STATUS_ISSUED,
                    'license_id' => $lockedLicense->id,
                    'license_installation_id' => $lockedInstallation->id,
                    'issued_by' => $actor?->id,
                    'issued_at' => $issuedAt,
                    'license_filename' => $package['filename'],
                    'license_file_sha256' => $package['sha256'],
                    'issued_file_contents' => $package['contents'],
                ]);
                $lockedLicense->update(['last_issued_at' => $issuedAt]);

                if ($current !== null) {
                    $this->audit(
                        'license_artifact_revision_superseded',
                        $lockedLicense,
                        $lockedInstallation,
                        $actor,
                        [
                            'superseded_issuance_id' => $current->issuance_uuid,
                            'superseded_revision' => $current->revision,
                            'new_revision' => $revision,
                        ],
                        $lockedRequest->request_id,
                    );
                }

                $this->audit(
                    $current === null
                        ? 'offline_license.issued'
                        : 'license_artifact_reissued',
                    $lockedLicense,
                    $lockedInstallation,
                    $actor,
                    [
                        'issuance_id' => $issuance->issuance_uuid,
                        'offline_activation_request_id' => $lockedRequest->id,
                        'revision' => $revision,
                        'artifact_sha256' => $package['sha256'],
                        'payload_sha256' => $issuance->payload_sha256,
                        'snapshot_sha256' => $snapshotHash,
                        'signing_key_id' => $package['signing_key_id'],
                        'issue_reason' => trim($reason),
                    ],
                    $lockedRequest->request_id,
                );

                return ['issuance' => $issuance, 'created' => true];
            }, 3);
        } catch (Throwable $exception) {
            if ($writtenPath !== null) {
                Storage::disk('local')->delete($writtenPath);
            }

            throw $exception;
        }
    }

    public function contents(OfflineLicenseIssuance $issuance): string
    {
        if (str_starts_with($issuance->artifact_path, 'legacy-db://')) {
            $contents = $issuance->artifact_contents;
        } else {
            if (! Storage::disk('local')->exists($issuance->artifact_path)) {
                throw new RuntimeException('The private license artifact is unavailable.');
            }

            $contents = Storage::disk('local')->get($issuance->artifact_path);
        }

        if (! is_string($contents) || ! hash_equals(
            $issuance->artifact_sha256,
            hash('sha256', $contents),
        )) {
            throw new RuntimeException('The stored license artifact failed integrity verification.');
        }

        return $contents;
    }

    private function snapshot(
        License $license,
        LicenseInstallation $installation,
        OfflineActivationRequest $request,
    ): array {
        return [
            'schema_version' => 3,
            'runtime_authority_format' => 1,
            'license_id' => $license->license_id,
            'installation_id' => $installation->installation_id,
            'installation_status' => $installation->status,
            'installation_revoked_at' => $installation->revoked_at
                ?->copy()
                ->utc()
                ->toIso8601String(),
            'installation_lease_epoch' => max(
                1,
                (int) $installation->lease_epoch,
            ),
            'customer_id' => $license->customer?->customer_code,
            'product' => $license->product?->code,
            'plan' => $license->plan?->code,
            'license_model' => $license->license_model,
            'deployment_mode' => $license->deployment_mode,
            'status' => $license->status,
            'max_users' => $license->max_users,
            'max_installations' => $license->max_installations,
            'modules' => $license->modules->pluck('code')->sort()->values()->all(),
            'starts_at' => $license->starts_at?->copy()->utc()->toIso8601String(),
            'expires_at' => $license->expires_at?->copy()->utc()->toIso8601String(),
            'grace_ends_at' => $license->grace_ends_at?->copy()->utc()->toIso8601String(),
            'maintenance_expires_at' => $license->maintenance_expires_at?->copy()->utc()->toIso8601String(),
            'version_entitlement' => $license->version_entitlement,
            'license_metadata' => $license->metadata,
            'device_key_id' => app(OfflineActivationCipher::class)
                ->recipientKeyIdFromBase64($request->device_public_key),
            'hardware_identity' => $request->payload['hardware_identity'] ?? null,
        ];
    }

    private function audit(
        string $eventType,
        License $license,
        LicenseInstallation $installation,
        ?User $actor,
        array $context,
        ?string $requestId = null,
    ): void {
        LicenseEvent::query()->create([
            'customer_id' => $license->customer_id,
            'license_id' => $license->id,
            'license_installation_id' => $installation->id,
            'actor_id' => $actor?->id,
            'event_type' => $eventType,
            'outcome' => LicenseEvent::OUTCOME_SUCCESS,
            'source' => LicenseEvent::SOURCE_PORTAL,
            'request_id' => $requestId,
            'message' => $eventType,
            'context' => $context,
            'occurred_at' => now(),
        ]);
    }
}
