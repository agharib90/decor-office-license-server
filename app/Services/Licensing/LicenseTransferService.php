<?php

namespace App\Services\Licensing;

use App\Exceptions\CommercialLicenseException;
use App\Models\License;
use App\Models\LicenseEvent;
use App\Models\LicenseInstallation;
use App\Models\LicenseTransferRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class LicenseTransferService
{
    public function __construct(
        private readonly LicenseTransferStateMachine $states,
        private readonly DeviceCredentialService $credentials,
        private readonly LeaseIssuanceService $leases,
        private readonly CommercialLicenseDocumentService $documents,
        private readonly CanonicalJson $canonicalJson,
    ) {}

    /** @param array<string,mixed> $data */
    public function request(array $data): array
    {
        $requestHash = hash('sha256', $this->canonicalJson->encode($data));

        return DB::transaction(function () use ($data, $requestHash): array {
            $existing = LicenseTransferRequest::query()
                ->where('idempotency_key', $data['idempotency_key'])
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                if (! hash_equals($existing->request_hash, $requestHash)) {
                    throw new CommercialLicenseException(
                        'IDEMPOTENCY_KEY_REUSED',
                        'The idempotency key was already used with another transfer request.',
                        409,
                    );
                }

                return $this->requestResponse(
                    $existing,
                    Crypt::decryptString($existing->claim_token_ciphertext),
                    true,
                );
            }

            $license = License::query()
                ->where('license_id', $data['license_id'])
                ->lockForUpdate()
                ->first();
            $old = LicenseInstallation::query()
                ->where('installation_id', $data['old_installation_id'])
                ->lockForUpdate()
                ->first();

            if ($license === null || $old === null || $old->license_id !== $license->id) {
                throw new CommercialLicenseException(
                    'TRANSFER_SOURCE_NOT_FOUND',
                    'The source license installation could not be verified.',
                    404,
                );
            }

            if (! in_array($old->status, [
                LicenseInstallation::STATUS_ACTIVE,
                LicenseInstallation::STATUS_DISABLED,
            ], true)) {
                throw new CommercialLicenseException(
                    'TRANSFER_SOURCE_UNAVAILABLE',
                    'The source installation is not eligible for transfer.',
                    409,
                );
            }

            if (hash_equals($data['old_installation_id'], $data['new_installation_id'])) {
                throw new CommercialLicenseException(
                    'TRANSFER_IDENTITIES_MATCH',
                    'A replacement transfer requires distinct installation identities.',
                    422,
                );
            }

            $pending = LicenseTransferRequest::query()
                ->where('old_installation_id', $old->id)
                ->whereIn('status', [
                    LicenseTransferStateMachine::REQUESTED,
                    LicenseTransferStateMachine::IDENTITY_VERIFIED,
                    LicenseTransferStateMachine::APPROVED,
                    LicenseTransferStateMachine::OLD_REVOCATION_PENDING,
                    LicenseTransferStateMachine::NEW_ISSUED,
                ])
                ->lockForUpdate()
                ->first();

            if ($pending !== null) {
                throw new CommercialLicenseException(
                    'TRANSFER_ALREADY_PENDING',
                    'A transfer is already pending for the source installation.',
                    409,
                );
            }

            $new = LicenseInstallation::query()
                ->where('installation_id', $data['new_installation_id'])
                ->lockForUpdate()
                ->first();

            if ($new !== null && $new->license_id !== $license->id) {
                throw new CommercialLicenseException(
                    'TRANSFER_DESTINATION_CONFLICT',
                    'The destination installation belongs to another license.',
                    409,
                );
            }

            $new ??= $license->installations()->create([
                'installation_id' => $data['new_installation_id'],
                'status' => LicenseInstallation::STATUS_DISABLED,
                'lease_epoch' => max(1, (int) $old->lease_epoch + 1),
                'last_lease_sequence' => 0,
                'machine_name' => $data['machine_name'] ?? null,
                'application_version' => $data['application_version'] ?? null,
                'device_fingerprint' => $data['device_fingerprint'],
                'device_public_key' => $data['device_public_key'],
                'device_key_id' => $data['device_key_id'],
                'first_seen_at' => now(),
                'last_seen_at' => now(),
                'metadata' => ['transfer_candidate' => true],
            ]);
            $claimToken = Str::random(64);
            $transfer = LicenseTransferRequest::query()->create([
                'transfer_id' => (string) Str::uuid(),
                'license_id' => $license->id,
                'old_installation_id' => $old->id,
                'new_installation_id' => $new->id,
                'status' => LicenseTransferStateMachine::REQUESTED,
                'reason' => $data['reason'] ?? null,
                'evidence' => $data['evidence'],
                'requested_at' => now(),
                'expires_at' => now()->addDays(max(1, (int) config('license.v2.transfer_expiry_days', 7))),
                'idempotency_key' => $data['idempotency_key'],
                'request_hash' => $requestHash,
                'claim_token_hash' => hash('sha256', $claimToken),
                'claim_token_ciphertext' => Crypt::encryptString($claimToken),
                'audit_correlation_id' => (string) Str::uuid(),
            ]);
            $this->states->transition($transfer, LicenseTransferStateMachine::IDENTITY_VERIFIED);
            $transfer->forceFill(['verified_at' => now()])->save();
            $this->audit($transfer, 'v2.transfer.requested', null, [
                'old_installation_id' => $old->installation_id,
                'new_installation_id' => $new->installation_id,
            ]);

            return $this->requestResponse($transfer, $claimToken, false);
        }, 3);
    }

    public function status(string $transferId, string $claimToken): array
    {
        $transfer = LicenseTransferRequest::query()
            ->where('transfer_id', $transferId)
            ->first();

        if ($transfer === null || ! hash_equals(
            $transfer->claim_token_hash,
            hash('sha256', $claimToken),
        )) {
            throw new CommercialLicenseException(
                'TRANSFER_CLAIM_INVALID',
                'The transfer claim is invalid.',
                401,
            );
        }

        if (! $this->states->isTerminal($transfer->status) && $transfer->expires_at->isPast()) {
            DB::transaction(function () use ($transfer): void {
                $locked = LicenseTransferRequest::query()->lockForUpdate()->findOrFail($transfer->id);
                if (! $this->states->isTerminal($locked->status) && $locked->expires_at->isPast()) {
                    $this->states->transition($locked, LicenseTransferStateMachine::EXPIRED);
                }
            });
            $transfer->refresh();
        }

        return [
            'success' => true,
            'transfer_id' => $transfer->transfer_id,
            'status' => $transfer->status,
            'expires_at' => $transfer->expires_at->toIso8601String(),
            'result' => $transfer->status === LicenseTransferStateMachine::COMPLETED
                ? $transfer->result_envelope
                : null,
            'failure_code' => $transfer->failure_code,
        ];
    }

    /** @param array<string,mixed> $options */
    public function approve(
        LicenseTransferRequest $transfer,
        User $actor,
        string $password,
        array $options = [],
    ): array {
        if (! Hash::check($password, $actor->password)) {
            throw new CommercialLicenseException(
                'PASSWORD_CONFIRMATION_FAILED',
                'Recent password confirmation is required.',
                422,
            );
        }

        return DB::transaction(function () use ($transfer, $actor, $options): array {
            $transfer = LicenseTransferRequest::query()
                ->whereKey($transfer->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($transfer->status === LicenseTransferStateMachine::COMPLETED) {
                return $transfer->result_envelope;
            }

            if ($transfer->status !== LicenseTransferStateMachine::IDENTITY_VERIFIED) {
                throw new CommercialLicenseException(
                    'TRANSFER_NOT_APPROVABLE',
                    'The transfer is not awaiting approval.',
                    409,
                );
            }

            if ($transfer->expires_at->isPast()) {
                $this->states->transition($transfer, LicenseTransferStateMachine::EXPIRED);
                throw new CommercialLicenseException('TRANSFER_EXPIRED', 'The transfer request expired.', 409);
            }

            $license = License::query()->with(['customer', 'plan', 'modules'])
                ->whereKey($transfer->license_id)->lockForUpdate()->firstOrFail();
            $old = LicenseInstallation::query()->whereKey($transfer->old_installation_id)
                ->lockForUpdate()->firstOrFail();
            $new = LicenseInstallation::query()->whereKey($transfer->new_installation_id)
                ->lockForUpdate()->firstOrFail();

            if ($license->license_model === License::MODEL_PERPETUAL
                && ! ($options['acknowledge_offline_limitation'] ?? false)) {
                throw new CommercialLicenseException(
                    'OFFLINE_REVOCATION_ACKNOWLEDGEMENT_REQUIRED',
                    'Perpetual offline artifacts cannot be remotely recalled; operator acknowledgement is required.',
                    422,
                );
            }

            $otherActive = $license->installations()
                ->where('status', LicenseInstallation::STATUS_ACTIVE)
                ->whereKeyNot($old->id)
                ->whereKeyNot($new->id)
                ->count();
            if ($otherActive >= max(1, (int) $license->max_installations)) {
                throw new CommercialLicenseException(
                    'INSTALLATION_CAPACITY_EXCEEDED',
                    'The transfer would exceed installation capacity.',
                    409,
                );
            }

            $this->states->transition($transfer, LicenseTransferStateMachine::APPROVED);
            $this->states->transition($transfer, LicenseTransferStateMachine::OLD_REVOCATION_PENDING);
            $at = CarbonImmutable::now('UTC');
            $this->credentials->revokeActive($old, $at);
            $this->leases->revokeCurrent($old, $at);
            $old->forceFill([
                'status' => LicenseInstallation::STATUS_TRANSFERRED,
                'lease_epoch' => max(1, (int) $old->lease_epoch + 1),
                'last_lease_sequence' => 0,
                'revoked_at' => $at,
                'metadata' => array_merge($old->metadata ?? [], [
                    'transferred_to' => $new->installation_id,
                    'transfer_id' => $transfer->transfer_id,
                    'offline_artifact_recallable' => false,
                ]),
            ])->save();
            $new->forceFill([
                'status' => LicenseInstallation::STATUS_ACTIVE,
                'lease_epoch' => max((int) $new->lease_epoch, (int) $old->lease_epoch),
                'last_lease_sequence' => 0,
                'activated_at' => $at,
                'last_seen_at' => $at,
                'revoked_at' => null,
                'metadata' => array_merge($new->metadata ?? [], [
                    'transfer_candidate' => false,
                    'transferred_from' => $old->installation_id,
                    'transfer_id' => $transfer->transfer_id,
                ]),
            ])->save();
            $credential = $this->credentials->issue(
                $new,
                (string) $new->device_public_key,
                (string) $new->device_fingerprint,
                $new->device_key_id,
            );
            $document = $this->documents->issue($license, $new, $at);
            $lease = $this->leases->issue(
                $license,
                $new,
                $transfer->transfer_id,
                $transfer->request_hash,
                $at,
            );
            $this->states->transition(
                $transfer,
                $license->license_model === License::MODEL_PERPETUAL
                    ? LicenseTransferStateMachine::OFFLINE_EXPIRY_PENDING
                    : LicenseTransferStateMachine::NEW_ISSUED,
            );

            $result = [
                'installation_id' => $new->installation_id,
                'device_credential' => $credential['delivery'],
                'license_document' => $document,
                'lease' => $lease['envelope'],
                'offline_revocation_policy' => $license->license_model === License::MODEL_PERPETUAL
                    ? 'future_reissue_blocked_old_artifact_not_remotely_recallable'
                    : 'old_device_rejected_at_next_contact',
            ];
            $this->states->transition($transfer, LicenseTransferStateMachine::COMPLETED);
            $transfer->forceFill([
                'approved_at' => $at,
                'approved_by' => $actor->id,
                'result_envelope' => $result,
            ])->save();
            $this->audit($transfer, 'v2.transfer.completed', $actor, [
                'old_before' => ['installation_id' => $old->installation_id, 'status' => LicenseInstallation::STATUS_ACTIVE],
                'old_after' => ['installation_id' => $old->installation_id, 'status' => $old->status],
                'new_after' => ['installation_id' => $new->installation_id, 'status' => $new->status, 'epoch' => $new->lease_epoch],
                'lease_sequence' => $lease['lease']->sequence,
            ]);

            return $result;
        }, 3);
    }

    public function reject(LicenseTransferRequest $transfer, User $actor, string $password, ?string $reason): void
    {
        if (! Hash::check($password, $actor->password)) {
            throw new CommercialLicenseException('PASSWORD_CONFIRMATION_FAILED', 'Recent password confirmation is required.', 422);
        }

        DB::transaction(function () use ($transfer, $actor, $reason): void {
            $transfer = LicenseTransferRequest::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            if ($transfer->status === LicenseTransferStateMachine::REJECTED) {
                return;
            }
            if (! in_array($transfer->status, [LicenseTransferStateMachine::REQUESTED, LicenseTransferStateMachine::IDENTITY_VERIFIED], true)) {
                throw new CommercialLicenseException('TRANSFER_NOT_REJECTABLE', 'The transfer cannot be rejected.', 409);
            }
            $this->states->transition($transfer, LicenseTransferStateMachine::REJECTED);
            $transfer->forceFill([
                'rejected_at' => now(), 'rejected_by' => $actor->id,
                'reason' => $reason ?: $transfer->reason,
            ])->save();
            $this->audit($transfer, 'v2.transfer.rejected', $actor, ['reason' => $reason]);
        });
    }

    private function requestResponse(LicenseTransferRequest $transfer, string $claimToken, bool $replayed): array
    {
        return [
            'success' => true,
            'transfer_id' => $transfer->transfer_id,
            'status' => $transfer->status,
            'claim_token' => $claimToken,
            'expires_at' => $transfer->expires_at->toIso8601String(),
            'replayed' => $replayed,
        ];
    }

    /** @param array<string,mixed> $context */
    private function audit(LicenseTransferRequest $transfer, string $type, ?User $actor, array $context): void
    {
        LicenseEvent::query()->create([
            'customer_id' => $transfer->license->customer_id,
            'license_id' => $transfer->license_id,
            'license_installation_id' => $transfer->new_installation_id,
            'actor_id' => $actor?->id,
            'event_type' => $type,
            'outcome' => LicenseEvent::OUTCOME_SUCCESS,
            'source' => $actor ? LicenseEvent::SOURCE_PORTAL : LicenseEvent::SOURCE_API,
            'request_id' => $transfer->audit_correlation_id,
            'message' => $type,
            'context' => array_merge(['transfer_id' => $transfer->transfer_id], $context),
            'occurred_at' => now(),
        ]);
    }
}
