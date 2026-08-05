<?php

namespace App\Services\Licensing;

use App\Models\License;
use App\Models\LicenseEvent;
use App\Models\LicenseInstallation;
use App\Models\OfflineActivationRequest;
use App\Models\OfflineLicenseIssuance;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class SameDeviceRebindService
{
    public function __construct(
        private readonly HardwareIdentityMatcher $matcher,
        private readonly OfflineActivationCipher $cipher,
        private readonly OfflineLicenseIssuanceService $issuances,
    ) {}

    /**
     * @return array{issuance:OfflineLicenseIssuance,match:array<string,mixed>}|null
     */
    public function preview(
        OfflineActivationRequest $request,
        License $license,
    ): ?array {
        if (($request->payload['request_type'] ?? null) !== 'same_device_recovery') {
            return null;
        }

        $claimedLicenseId = trim((string) (
            $request->payload['current_license_id'] ?? ''
        ));

        if (
            $claimedLicenseId !== ''
            && ! hash_equals($license->license_id, $claimedLicenseId)
        ) {
            return null;
        }

        $candidateHardware = $request->payload['hardware_identity'] ?? null;

        if (! is_array($candidateHardware)) {
            return null;
        }

        return OfflineLicenseIssuance::query()
            ->with(['installation', 'license'])
            ->where('license_id', $license->id)
            ->where('is_current', true)
            ->whereNotNull('hardware_identity_snapshot_json')
            ->get()
            ->filter(fn (OfflineLicenseIssuance $issuance): bool => $issuance->installation?->status
                    === LicenseInstallation::STATUS_ACTIVE
            )
            ->map(function (OfflineLicenseIssuance $issuance) use (
                $candidateHardware,
            ): array {
                return [
                    'issuance' => $issuance,
                    'match' => $this->matcher->compare(
                        $issuance->hardware_identity_snapshot_json,
                        $candidateHardware,
                    ),
                ];
            })
            ->sortByDesc(fn (array $candidate): float => (float) $candidate['match']['confidence']
            )
            ->first();
    }

    /**
     * @return array{
     *   approved:bool,
     *   decision:string,
     *   match:array<string,mixed>,
     *   issuance?:OfflineLicenseIssuance,
     *   installation?:LicenseInstallation
     * }
     */
    public function approve(
        OfflineActivationRequest $request,
        License $license,
        User $actor,
        string $reason,
        string $idempotencyKey,
    ): array {
        if (! Str::isUuid($idempotencyKey)) {
            throw new RuntimeException('A valid rebind idempotency key is required.');
        }

        return DB::transaction(function () use (
            $request,
            $license,
            $actor,
            $reason,
            $idempotencyKey,
        ): array {
            $lockedRequest = OfflineActivationRequest::query()
                ->whereKey($request->id)
                ->lockForUpdate()
                ->firstOrFail();
            $lockedLicense = License::query()
                ->with(['customer', 'product', 'plan', 'modules'])
                ->whereKey($license->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $lockedRequest->rebind_idempotency_key === $idempotencyKey
                && $lockedRequest->rebind_status === 'approved'
            ) {
                $existing = OfflineLicenseIssuance::query()
                    ->where(
                        'offline_activation_request_id',
                        $lockedRequest->id,
                    )
                    ->latest('revision')
                    ->firstOrFail();

                return [
                    'approved' => true,
                    'decision' => HardwareIdentityMatcher::SAME_DEVICE,
                    'match' => $lockedRequest->hardware_match_json ?? [],
                    'issuance' => $existing,
                    'installation' => $existing->installation,
                ];
            }

            if (
                $lockedRequest->rebind_idempotency_key !== null
                && $lockedRequest->rebind_idempotency_key !== $idempotencyKey
            ) {
                throw new RuntimeException(
                    'This recovery request was already reviewed with another idempotency key.',
                );
            }

            if (
                ($lockedRequest->payload['request_type'] ?? null)
                    !== 'same_device_recovery'
            ) {
                throw new RuntimeException(
                    'Only same-device recovery requests may use this operation.',
                );
            }

            $preview = $this->preview($lockedRequest, $lockedLicense);

            if ($preview === null) {
                throw new RuntimeException(
                    'No previous hash-only hardware identity is available for comparison.',
                );
            }

            /** @var OfflineLicenseIssuance $oldIssuance */
            $oldIssuance = $preview['issuance'];
            $match = $preview['match'];
            $oldInstallation = LicenseInstallation::query()
                ->whereKey($oldIssuance->license_installation_id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->audit(
                'hardware_identity_compared',
                $lockedLicense,
                $oldInstallation,
                $actor,
                [
                    'decision' => $match['decision'],
                    'score' => $match['score'],
                    'possible_score' => $match['possible_score'],
                    'confidence' => $match['confidence'],
                    'matched' => $match['matched'],
                    'conflicting' => $match['conflicting'],
                    'unavailable' => $match['unavailable'],
                    'strong_conflicts' => $match['strong_conflicts'],
                ],
            );

            if ($match['decision'] !== HardwareIdentityMatcher::SAME_DEVICE) {
                $status = $match['decision']
                    === HardwareIdentityMatcher::DIFFERENT_DEVICE
                        ? 'requires_transfer'
                        : 'manual_review';
                $lockedRequest->update([
                    'rebind_status' => $status,
                    'rebind_license_id' => $lockedLicense->id,
                    'rebind_old_installation_id' => $oldInstallation->id,
                    'hardware_match_json' => $match,
                    'rebind_reason' => trim($reason),
                    'rebind_reviewed_by' => $actor->id,
                    'rebind_reviewed_at' => now(),
                    'rebind_idempotency_key' => $idempotencyKey,
                ]);
                $this->audit(
                    'same_device_rebind_rejected',
                    $lockedLicense,
                    $oldInstallation,
                    $actor,
                    [
                        'decision' => $match['decision'],
                        'reason' => trim($reason),
                        'next_workflow' => 'license_transfer',
                    ],
                );

                return [
                    'approved' => false,
                    'decision' => $match['decision'],
                    'match' => $match,
                ];
            }

            if ($oldInstallation->status !== LicenseInstallation::STATUS_ACTIVE) {
                throw new RuntimeException(
                    'The previous installation no longer has active authority.',
                );
            }

            $conflict = LicenseInstallation::query()
                ->where('installation_id', $lockedRequest->installation_id)
                ->lockForUpdate()
                ->first();

            if ($conflict !== null) {
                throw new RuntimeException(
                    'The new installation identifier is already registered.',
                );
            }

            $before = [
                'license_id' => $lockedLicense->license_id,
                'starts_at' => $lockedLicense->starts_at?->toIso8601String(),
                'expires_at' => $lockedLicense->expires_at?->toIso8601String(),
                'max_installations' => $lockedLicense->max_installations,
                'old_installation_id' => $oldInstallation->installation_id,
                'old_installation_status' => $oldInstallation->status,
            ];
            $oldMetadata = array_merge($oldInstallation->metadata ?? [], [
                'authority_disabled_reason' => 'rebound_same_device',
                'rebound_to_installation_id' => $lockedRequest->installation_id,
            ]);
            $oldInstallation->update([
                'status' => LicenseInstallation::STATUS_REVOKED,
                'revoked_at' => now(),
                'metadata' => $oldMetadata,
            ]);

            $deviceKeyId = $this->cipher->recipientKeyIdFromBase64(
                $lockedRequest->device_public_key,
            );
            $newInstallation = $lockedLicense->installations()->create([
                'installation_id' => $lockedRequest->installation_id,
                'status' => LicenseInstallation::STATUS_ACTIVE,
                'machine_name' => $lockedRequest->machine_name,
                'application_version' => $lockedRequest->application_version,
                'activated_at' => now(),
                'first_seen_at' => now(),
                'metadata' => [
                    'offline_activation' => true,
                    'same_device_rebind' => true,
                    'rebound_from_installation_id' => $oldInstallation->installation_id,
                    'device_fingerprint' => $lockedRequest->device_fingerprint,
                    'device_key_id' => $deviceKeyId,
                    'latest_activation_request_id' => $lockedRequest->request_id,
                ],
            ]);

            $issued = $this->issuances->issue(
                $lockedLicense,
                $newInstallation,
                $lockedRequest,
                $actor,
                trim($reason),
                $idempotencyKey,
            );
            $lockedRequest->refresh();
            $lockedRequest->update([
                'rebind_status' => 'approved',
                'rebind_license_id' => $lockedLicense->id,
                'rebind_old_installation_id' => $oldInstallation->id,
                'hardware_match_json' => $match,
                'rebind_reason' => trim($reason),
                'rebind_reviewed_by' => $actor->id,
                'rebind_reviewed_at' => now(),
                'rebind_idempotency_key' => $idempotencyKey,
            ]);

            $after = [
                'license_id' => $lockedLicense->license_id,
                'starts_at' => $lockedLicense->starts_at?->toIso8601String(),
                'expires_at' => $lockedLicense->expires_at?->toIso8601String(),
                'max_installations' => $lockedLicense->max_installations,
                'old_installation_id' => $oldInstallation->installation_id,
                'old_installation_status' => LicenseInstallation::STATUS_REVOKED,
                'new_installation_id' => $newInstallation->installation_id,
                'new_installation_status' => $newInstallation->status,
                'capacity_impact' => 0,
            ];
            LicenseEvent::query()->create([
                'customer_id' => $lockedLicense->customer_id,
                'license_id' => $lockedLicense->id,
                'license_installation_id' => $newInstallation->id,
                'actor_id' => $actor->id,
                'event_type' => 'same_device_rebind_approved',
                'outcome' => LicenseEvent::OUTCOME_SUCCESS,
                'source' => LicenseEvent::SOURCE_PORTAL,
                'request_id' => $lockedRequest->request_id,
                'message' => 'Same-device authority rebind approved.',
                'before_state' => $before,
                'after_state' => $after,
                'context' => [
                    'reason' => trim($reason),
                    'hardware_match' => $match,
                    'artifact_revision' => $issued['issuance']->revision,
                    'artifact_sha256' => $issued['issuance']->artifact_sha256,
                ],
                'occurred_at' => now(),
            ]);

            return [
                'approved' => true,
                'decision' => $match['decision'],
                'match' => $match,
                'issuance' => $issued['issuance'],
                'installation' => $newInstallation,
            ];
        }, 3);
    }

    private function audit(
        string $type,
        License $license,
        LicenseInstallation $installation,
        User $actor,
        array $context,
    ): void {
        LicenseEvent::query()->create([
            'customer_id' => $license->customer_id,
            'license_id' => $license->id,
            'license_installation_id' => $installation->id,
            'actor_id' => $actor->id,
            'event_type' => $type,
            'outcome' => LicenseEvent::OUTCOME_SUCCESS,
            'source' => LicenseEvent::SOURCE_PORTAL,
            'message' => $type,
            'context' => $context,
            'occurred_at' => now(),
        ]);
    }
}
