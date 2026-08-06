<?php

namespace App\Services\Licensing;

use App\Exceptions\CommercialLicenseException;
use App\Models\License;
use App\Models\LicenseInstallation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class CommercialLicenseDocumentService
{
    public function __construct(
        private readonly LicenseLeaseSigner $signer,
        private readonly LicenseAuthorityRevisionService $revisions,
    ) {}

    /** @return array<string,mixed> */
    public function issue(
        License $license,
        LicenseInstallation $installation,
        ?CarbonImmutable $issuedAt = null,
    ): array {
        $issuedAt ??= CarbonImmutable::now('UTC');
        $license->loadMissing([
            'customer',
            'plan',
            'modules',
        ]);

        if (
            $license->customer === null
            || $license->starts_at === null
            || $license->expires_at === null
        ) {
            throw new CommercialLicenseException(
                'LICENSE_DOCUMENT_UNAVAILABLE',
                'The license cannot be represented by the current client schema.',
                409,
            );
        }

        $status = match ($license->status) {
            License::STATUS_TRIAL => License::STATUS_TRIAL,
            License::STATUS_SUSPENDED,
            License::STATUS_READ_ONLY => License::STATUS_SUSPENDED,
            License::STATUS_REVOKED,
            License::STATUS_EXPIRED => License::STATUS_REVOKED,
            default => License::STATUS_ACTIVE,
        };
        $modules = $license->modules
            ->pluck('code')
            ->map(static fn (mixed $code): string => (string) $code)
            ->unique()
            ->sort()
            ->values()
            ->all();

        $artifactRevision = $this->revisions->next($installation);

        return $this->signer->signV2Envelope([
            'document_id' => (string) Str::uuid(),
            'artifact_revision' => $artifactRevision,
            'license_id' => $license->license_id,
            'installation_id' => $installation->installation_id,
            'customer_id' => (string) $license->customer->customer_code,
            'customer_name' => $license->customer->name,
            'plan' => $license->plan?->code ?? 'custom',
            'license_model' => $license->license_model,
            'status' => $status,
            'max_users' => $license->max_users,
            'modules' => $modules,
            'issued_at' => $issuedAt->toIso8601String(),
            'starts_at' => $license->starts_at
                ->toImmutable()
                ->utc()
                ->toIso8601String(),
            'expires_at' => $license->expires_at
                ->toImmutable()
                ->utc()
                ->toIso8601String(),
            'maintenance_expires_at' => $license->maintenance_expires_at
                ?->toImmutable()
                ->utc()
                ->toIso8601String(),
            'version_entitlement' => $license->version_entitlement,
        ]);
    }
}
