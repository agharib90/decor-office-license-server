<?php

namespace App\Services\Licensing;

use App\Exceptions\CommercialLicenseException;
use App\Models\License;
use App\Models\LicenseIdempotencyRequest;
use App\Models\LicenseInstallation;

class LicenseIdempotencyService
{
    public function requestHash(string $rawBody): string
    {
        return hash('sha256', $rawBody);
    }

    public function claim(
        string $requestId,
        string $operation,
        string $requestHash,
        ?License $license = null,
        ?LicenseInstallation $installation = null,
    ): LicenseIdempotencyRequest {
        $existing = LicenseIdempotencyRequest::query()
            ->where('request_id', $requestId)
            ->lockForUpdate()
            ->first();

        if ($existing !== null) {
            if (
                ! hash_equals($existing->operation, $operation)
                || ! hash_equals($existing->request_hash, $requestHash)
            ) {
                throw new CommercialLicenseException(
                    'IDEMPOTENCY_CONFLICT',
                    'The request ID was already used for a different request.',
                    409,
                );
            }

            if (
                $existing->completed_at === null
                || $existing->response_status === null
                || $existing->response_envelope === null
            ) {
                throw new CommercialLicenseException(
                    'REQUEST_IN_PROGRESS',
                    'The matching request is still being processed.',
                    409,
                    true,
                );
            }

            return $existing;
        }

        return LicenseIdempotencyRequest::query()->create([
            'request_id' => $requestId,
            'operation' => $operation,
            'license_id' => $license?->id,
            'license_installation_id' => $installation?->id,
            'request_hash' => $requestHash,
        ]);
    }

    /** @param array<string,mixed> $response */
    public function complete(
        LicenseIdempotencyRequest $request,
        int $status,
        array $response,
        ?License $license = null,
        ?LicenseInstallation $installation = null,
    ): LicenseIdempotencyRequest {
        $request->forceFill([
            'license_id' => $license?->id ?? $request->license_id,
            'license_installation_id' => $installation?->id ?? $request->license_installation_id,
            'response_status' => $status,
            'response_envelope' => $response,
            'completed_at' => now(),
        ])->save();

        return $request->fresh();
    }

    public function isReplay(LicenseIdempotencyRequest $request): bool
    {
        return $request->completed_at !== null;
    }
}
