<?php

namespace App\Services\Licensing;

use App\Models\License;
use App\Models\LicenseInstallation;
use App\Models\OfflineActivationRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use JsonException;

class OfflineLicenseIssuer
{
    public function __construct(
        private readonly LicenseLeaseSigner $signer,
        private readonly OfflineActivationCipher $cipher,
    ) {
    }

    public function issue(
        License $license,
        LicenseInstallation $installation,
        OfflineActivationRequest $activationRequest,
    ): array {
        $license->loadMissing([
            'product',
            'plan',
            'modules',
        ]);

        $issuedAt = CarbonImmutable::now('UTC');
        $moduleCodes = $license->modules
            ->pluck('code')
            ->map(static fn (mixed $code): string => (string) $code)
            ->unique()
            ->sort()
            ->values()
            ->all();
        $deviceKeyId = $this->cipher
            ->recipientKeyIdFromBase64(
                $activationRequest->device_public_key,
            );

        $claims = [
            'license_file_id' => (string) Str::uuid(),
            'request_id' => $activationRequest->request_id,
            'license_id' => $license->license_id,
            'installation_id' => $installation->installation_id,
            'product_code' => $license->product->code,
            'deployment_mode' => $license->deployment_mode,
            'device_fingerprint' =>
                $activationRequest->device_fingerprint,
            'device_key_id' => $deviceKeyId,
            'plan_code' => $license->plan?->code,
            'license_model' => $license->license_model,
            'license_status' => $license->status,
            'access_mode' => $license->status
                === License::STATUS_READ_ONLY
                    ? 'read_only'
                    : 'full',
            'max_users' => $license->max_users,
            'modules' => $moduleCodes,
            'starts_at' => $license->starts_at
                ?->copy()
                ->utc()
                ->toIso8601String(),
            'expires_at' => $license->expires_at
                ?->copy()
                ->utc()
                ->toIso8601String(),
            'grace_ends_at' => $license->grace_ends_at
                ?->copy()
                ->utc()
                ->toIso8601String(),
            'effective_expires_at' =>
                $license->status === License::STATUS_GRACE
                    ? $license->grace_ends_at
                        ?->copy()
                        ->utc()
                        ->toIso8601String()
                    : $license->expires_at
                        ?->copy()
                        ->utc()
                        ->toIso8601String(),
            'maintenance_expires_at' =>
                $license->maintenance_expires_at
                    ?->copy()
                    ->utc()
                    ->toIso8601String(),
            'version_entitlement' =>
                $license->version_entitlement,
            'issued_at' => $issuedAt->toIso8601String(),
        ];

        $signedLicense = $this->signer->signClaims($claims);

        $payload = [
            'schema_version' => 1,
            'license_id' => $license->license_id,
            'installation_id' => $installation->installation_id,
            'product_code' => $license->product->code,
            'deployment_mode' => $license->deployment_mode,
            'device_fingerprint' =>
                $activationRequest->device_fingerprint,
            'device_key_id' => $deviceKeyId,
            'issued_at' => $issuedAt->toIso8601String(),
            'signed_license' => $signedLicense,
        ];

        $envelope = $this->cipher->encryptLicensePackage(
            $payload,
            $activationRequest->device_public_key,
        );

        try {
            $contents = json_encode(
                $envelope,
                JSON_THROW_ON_ERROR
                | JSON_PRETTY_PRINT
                | JSON_UNESCAPED_SLASHES
                | JSON_UNESCAPED_UNICODE,
            );
        } catch (JsonException $exception) {
            throw new \RuntimeException(
                'تعذّر تجهيز ملف الرخصة للتنزيل.',
                previous: $exception,
            );
        }

        $productCode = preg_replace(
            '/[^a-z0-9_-]+/i',
            '-',
            $license->product->code,
        ) ?: 'decor-office';
        $installationSuffix = substr(
            str_replace('-', '', $installation->installation_id),
            -12,
        );
        $filename = sprintf(
            '%s-license-%s.dolic',
            strtolower($productCode),
            $installationSuffix,
        );

        return [
            'envelope' => $envelope,
            'contents' => $contents,
            'filename' => $filename,
            'sha256' => hash('sha256', $contents),
            'claims' => $claims,
            'signing_key_id' => $signedLicense['key_id'],
            'device_key_id' => $deviceKeyId,
        ];
    }
}
