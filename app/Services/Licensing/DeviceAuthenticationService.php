<?php

namespace App\Services\Licensing;

use App\Exceptions\CommercialLicenseException;
use App\Models\LicenseDeviceCredential;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Throwable;

class DeviceAuthenticationService
{
    public function __construct(
        private readonly DeviceCredentialService $credentials,
    ) {}

    /** @param array<string,mixed> $data */
    public function authenticate(
        Request $request,
        array $data,
        bool $lockForUpdate = false,
    ): LicenseDeviceCredential {
        $requestId = trim((string) $request->header(
            'X-License-Request-ID',
        ));
        $installationId = trim((string) $request->header(
            'X-Installation-ID',
        ));
        $timestamp = trim((string) $request->header(
            'X-Device-Timestamp',
        ));
        $credentialId = trim((string) $request->header(
            'X-Device-Credential-ID',
        ));
        $signature = trim((string) $request->header(
            'X-Device-Signature',
        ));

        if (
            $requestId === ''
            || $installationId === ''
            || $timestamp === ''
            || $credentialId === ''
            || $signature === ''
        ) {
            throw new CommercialLicenseException(
                'DEVICE_AUTH_HEADERS_MISSING',
                'Device authentication headers are required.',
                401,
            );
        }

        if (! hash_equals((string) $data['request_id'], $requestId)) {
            throw new CommercialLicenseException(
                'REQUEST_ID_MISMATCH',
                'The request ID header does not match the body.',
                400,
            );
        }

        if (! hash_equals((string) $data['installation_id'], $installationId)) {
            throw new CommercialLicenseException(
                'INSTALLATION_ID_MISMATCH',
                'The installation ID header does not match the body.',
                400,
            );
        }

        if (! hash_equals((string) $data['client_time'], $timestamp)) {
            throw new CommercialLicenseException(
                'DEVICE_TIMESTAMP_MISMATCH',
                'The device timestamp header does not match the body.',
                400,
            );
        }

        try {
            $deviceTime = CarbonImmutable::parse($timestamp)->utc();
        } catch (Throwable) {
            throw new CommercialLicenseException(
                'DEVICE_TIMESTAMP_INVALID',
                'The device timestamp is invalid.',
                400,
            );
        }

        $skew = abs(
            CarbonImmutable::now('UTC')->diffInSeconds(
                $deviceTime,
                false,
            ),
        );

        if (
            $skew > max(
                1,
                (int) config(
                    'license.v2.device_timestamp_skew_seconds',
                    300,
                ),
            )
        ) {
            throw new CommercialLicenseException(
                'DEVICE_CLOCK_SKEW',
                'The device timestamp is outside the allowed window.',
                401,
            );
        }

        $query = LicenseDeviceCredential::query()
            ->with('installation')
            ->where('credential_id', $credentialId);

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $credential = $query->first();

        if (
            $credential === null
            || $credential->installation === null
            || ! hash_equals(
                $credential->installation->installation_id,
                $installationId,
            )
        ) {
            throw new CommercialLicenseException(
                'DEVICE_CREDENTIAL_INVALID',
                'The device credential is invalid.',
                401,
            );
        }

        if (
            $credential->credential_status
            !== LicenseDeviceCredential::STATUS_ACTIVE
            || $credential->revoked_at !== null
        ) {
            throw new CommercialLicenseException(
                'DEVICE_CREDENTIAL_REVOKED',
                'The device credential has been revoked.',
                401,
            );
        }

        if (
            $credential->expires_at !== null
            && $credential->expires_at->isPast()
        ) {
            throw new CommercialLicenseException(
                'DEVICE_CREDENTIAL_EXPIRED',
                'The device credential has expired.',
                401,
            );
        }

        $secret = $this->credentials->secret($credential);
        $expected = base64_encode(hash_hmac(
            'sha256',
            $this->canonicalRequest($request, $data),
            $secret,
            true,
        ));
        sodium_memzero($secret);

        if (! hash_equals($expected, $signature)) {
            throw new CommercialLicenseException(
                'DEVICE_SIGNATURE_INVALID',
                'The device request signature is invalid.',
                401,
            );
        }

        $credential->forceFill([
            'last_authenticated_at' => CarbonImmutable::now('UTC'),
        ])->save();

        return $credential->fresh();
    }

    /** @param array<string,mixed> $data */
    public function canonicalRequest(Request $request, array $data): string
    {
        return implode("\n", [
            strtoupper($request->getMethod()),
            '/'.ltrim($request->getPathInfo(), '/'),
            (string) $data['request_id'],
            (string) $data['installation_id'],
            (string) $data['client_time'],
            hash('sha256', $request->getContent()),
        ]);
    }
}
