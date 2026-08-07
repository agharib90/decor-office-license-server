<?php

namespace App\Services\Licensing;

use App\Models\License;
use App\Models\LicenseInstallation;
use App\Models\OfflineActivationRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use JsonException;
use RuntimeException;

class OfflineLicenseIssuer
{
    public function __construct(
        private readonly LicenseLeaseSigner $signer,
        private readonly OfflineActivationCipher $cipher,
    ) {}

    public function issue(
        License $license,
        LicenseInstallation $installation,
        OfflineActivationRequest $activationRequest,
        int $artifactRevision,
        ?array $signedLease,
    ): array {
        $license->loadMissing([
            'customer',
            'product',
            'plan',
            'modules',
        ]);

        if ($license->customer === null) {
            throw new RuntimeException(
                'لا يمكن إصدار ملف رخصة دون عميل مرتبط.',
            );
        }

        if (
            $license->starts_at === null
            || (
                $license->license_model
                    !== License::MODEL_PERPETUAL
                && $license->expires_at === null
            )
        ) {
            throw new RuntimeException(
                'بيانات مدة الرخصة غير مكتملة ولا يمكن تمثيلها داخل ملف Decor Office.',
            );
        }

        $status = $this->clientStatus($license->status);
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
        $documentId = (string) Str::uuid();

        $documentPayload = [
            'document_id' => $documentId,
            'artifact_revision' => $artifactRevision,
            'license_id' => $license->license_id,
            'installation_id' => $installation->installation_id,
            'customer_id' => (string) $license->customer->customer_code,
            'customer_name' => $license->customer->name,
            'plan' => $license->plan?->code ?? 'custom',
            'license_model' => $license->license_model,
            'status' => $status,
            'max_users' => $license->max_users,
            'modules' => $moduleCodes,
            'issued_at' => $issuedAt->toIso8601String(),
            'starts_at' => $license->starts_at
                ->copy()
                ->utc()
                ->toIso8601String(),
            'expires_at' => $license->expires_at
                ?->copy()
                ->utc()
                ->toIso8601String(),
            'maintenance_expires_at' => $license->maintenance_expires_at
                ?->copy()
                ->utc()
                ->toIso8601String(),
            'version_entitlement' => $license->version_entitlement,
        ];

        $signedLicense = $this->signer->signDocument(
            $documentPayload,
        );

        $payload = [
            'schema_version' => 2,
            'artifact_revision' => $artifactRevision,
            'license_id' => $license->license_id,
            'installation_id' => $installation->installation_id,
            'product_code' => $license->product->code,
            'deployment_mode' => $license->deployment_mode,
            'device_fingerprint' => $activationRequest->device_fingerprint,
            'device_key_id' => $deviceKeyId,
            'issued_at' => $issuedAt->toIso8601String(),
            'signed_license' => $signedLicense,
        ];

        if ($signedLease !== null) {
            $payload['signed_lease'] = $signedLease;
        }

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
            throw new RuntimeException(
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
            'claims' => $documentPayload,
            'signing_key_id' => $this->signer->keyId(),
            'device_key_id' => $deviceKeyId,
        ];
    }

    private function clientStatus(string $status): string
    {
        if (! in_array(
            $status,
            ['trial', 'active', 'suspended', 'revoked'],
            true,
        )) {
            throw new RuntimeException(
                'حالة الترخيص الحالية غير مدعومة في ملف Decor Office دون اتصال.',
            );
        }

        return $status;
    }
}
