<?php

namespace App\Services\Licensing;

use App\Models\CommercialLicenseLease;
use App\Models\License;
use App\Models\LicenseInstallation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use RuntimeException;

class LeaseIssuanceService
{
    public function __construct(
        private readonly LicenseLeaseSigner $signer,
        private readonly CommercialLicenseStatusService $statuses,
    ) {}

    /**
     * @return array{
     *   lease:CommercialLicenseLease,
     *   envelope:array<string,mixed>
     * }
     */
    public function issue(
        License $license,
        LicenseInstallation $installation,
        string $requestId,
        string $requestHash,
        ?CarbonImmutable $issuedAt = null,
    ): array {
        $issuedAt ??= CarbonImmutable::now('UTC');
        $validUntil = $issuedAt->addDays(max(
            1,
            (int) config('license.v2.lease_days', 14),
        ));

        if (
            $license->expires_at !== null
            && $license->expires_at->greaterThan($issuedAt)
            && $license->expires_at->lessThan($validUntil)
        ) {
            $validUntil = $license->expires_at->toImmutable();
        }

        $nextCheckAt = $issuedAt->addHours(max(
            1,
            (int) config('license.v2.next_check_hours', 24),
        ));

        if ($nextCheckAt->greaterThan($validUntil)) {
            $nextCheckAt = $validUntil;
        }

        return $this->persist(
            $license,
            $installation,
            $requestId,
            $requestHash,
            $issuedAt,
            $validUntil,
            $nextCheckAt,
        );
    }

    /**
     * Issue a signed runtime authority for an encrypted offline package.
     *
     * The offline authority remains bounded by the commercial license
     * expiry (or grace end) and does not require a heartbeat endpoint.
     *
     * @return array{
     *   lease:CommercialLicenseLease,
     *   envelope:array<string,mixed>
     * }
     */
    public function issueOffline(
        License $license,
        LicenseInstallation $installation,
        string $requestId,
        string $requestHash,
        ?CarbonImmutable $issuedAt = null,
    ): array {
        $issuedAt ??= CarbonImmutable::now('UTC');

        $validUntil = $license->status === License::STATUS_GRACE
            && $license->grace_ends_at !== null
                ? $license->grace_ends_at->toImmutable()->utc()
                : $license->expires_at?->toImmutable()->utc();

        if (
            $validUntil === null
            || $validUntil->lessThanOrEqualTo($issuedAt)
        ) {
            throw new RuntimeException(
                'The offline runtime authority has no usable validity window.',
            );
        }

        return $this->persist(
            $license,
            $installation,
            $requestId,
            $requestHash,
            $issuedAt,
            $validUntil,
            null,
            'offline',
        );
    }

    /**
     * @return array{
     *   lease:CommercialLicenseLease,
     *   envelope:array<string,mixed>
     * }
     */
    private function persist(
        License $license,
        LicenseInstallation $installation,
        string $requestId,
        string $requestHash,
        CarbonImmutable $issuedAt,
        CarbonImmutable $validUntil,
        ?CarbonImmutable $nextCheckAt,
        ?string $authorityMode = null,
    ): array {
        $epoch = max(1, (int) $installation->lease_epoch);
        $sequence = max(
            0,
            (int) $installation->last_lease_sequence,
        ) + 1;

        $payload = [
            'lease_id' => (string) Str::uuid(),
            'license_id' => $license->license_id,
            'installation_id' => $installation->installation_id,
            'sequence' => $sequence,
            'epoch' => $epoch,
            'status' => $this->statuses->leaseStatus(
                $license,
                $installation,
            ),
            'issued_at' => $issuedAt->toIso8601String(),
            'valid_from' => $issuedAt->toIso8601String(),
            'valid_until' => $validUntil->toIso8601String(),
        ];

        if ($authorityMode !== null) {
            $payload['authority_mode'] = $authorityMode;
        }

        if ($nextCheckAt !== null) {
            $payload['next_check_at'] =
                $nextCheckAt->toIso8601String();
        }

        $envelope = $this->signer->signV2Envelope($payload);

        CommercialLicenseLease::query()
            ->where(
                'license_installation_id',
                $installation->id,
            )
            ->where('is_current', true)
            ->update(['is_current' => false]);

        $lease = CommercialLicenseLease::query()->create([
            'lease_id' => $payload['lease_id'],
            'license_id' => $license->id,
            'license_installation_id' => $installation->id,
            'sequence' => $sequence,
            'epoch' => $epoch,
            'status' => $payload['status'],
            'request_id' => $requestId,
            'request_hash' => $requestHash,
            'issued_at' => $issuedAt,
            'valid_from' => $issuedAt,
            'valid_until' => $validUntil,
            'next_check_at' => $nextCheckAt,
            'is_current' => true,
            'response_envelope' => $envelope,
        ]);

        $installation->forceFill([
            'lease_epoch' => $epoch,
            'last_lease_sequence' => $sequence,
        ])->save();

        return [
            'lease' => $lease,
            'envelope' => $envelope,
        ];
    }

    public function revokeCurrent(
        LicenseInstallation $installation,
        ?CarbonImmutable $at = null,
    ): int {
        $at ??= CarbonImmutable::now('UTC');

        return CommercialLicenseLease::query()
            ->where(
                'license_installation_id',
                $installation->id,
            )
            ->where('is_current', true)
            ->update([
                'is_current' => false,
                'revoked_at' => $at,
                'updated_at' => $at,
            ]);
    }
}
