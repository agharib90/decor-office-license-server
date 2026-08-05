<?php

namespace App\Services\Licensing;

use App\Exceptions\InvalidLicenseLeaseException;
use App\Exceptions\LicenseSigningException;
use App\Models\License;
use App\Models\LicenseInstallation;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use JsonException;
use SodiumException;

class LicenseLeaseSigner
{
    public function __construct(
        private readonly CanonicalJson $canonicalJson,
    ) {}

    public function issue(
        License $license,
        LicenseInstallation $installation,
        array $moduleCodes,
        ?CarbonInterface $issuedAt = null,
    ): array {
        $issuedAt = $issuedAt === null
            ? CarbonImmutable::now('UTC')
            : CarbonImmutable::instance($issuedAt)->utc();

        $validUntil = $this->resolveValidUntil(
            $license,
            $issuedAt,
        );

        $moduleCodes = array_values(array_unique(array_map(
            static fn (mixed $code): string => (string) $code,
            $moduleCodes,
        )));

        $signed = $this->signClaims([
            'lease_id' => (string) Str::uuid(),
            'installation_id' => $installation->installation_id,
            'license_id' => $license->license_id,
            'product_code' => $license->product->code,
            'plan_code' => $license->plan?->code,
            'license_model' => $license->license_model,
            'license_status' => $license->status,
            'access_mode' => $license->status
                === License::STATUS_READ_ONLY
                    ? 'read_only'
                    : 'full',
            'max_users' => $license->max_users,
            'modules' => $moduleCodes,
            'issued_at' => $issuedAt->toIso8601String(),
            'valid_until' => $validUntil->toIso8601String(),
        ]);

        return array_merge($signed, [
            'issued_at' => $issuedAt->toIso8601String(),
            'valid_until' => $validUntil->toIso8601String(),
        ]);
    }

    public function signClaims(array $claims): array
    {
        $payloadData = array_merge($claims, [
            'schema_version' => 1,
            'issuer' => (string) config(
                'license.lease.issuer',
                'decor-office-license-server',
            ),
            'key_id' => $this->keyId(),
        ]);

        try {
            $json = json_encode(
                $payloadData,
                JSON_THROW_ON_ERROR
                | JSON_UNESCAPED_SLASHES
                | JSON_UNESCAPED_UNICODE,
            );
        } catch (JsonException $exception) {
            throw new LicenseSigningException(
                'Could not encode the signed license payload.',
                previous: $exception,
            );
        }

        $encodedPayload = $this->base64UrlEncode($json);

        try {
            $signature = sodium_crypto_sign_detached(
                $encodedPayload,
                $this->privateKey(),
            );
        } catch (SodiumException $exception) {
            throw new LicenseSigningException(
                'Could not sign the license payload.',
                previous: $exception,
            );
        }

        return [
            'algorithm' => 'Ed25519',
            'key_id' => $payloadData['key_id'],
            'payload' => $encodedPayload,
            'signature' => $this->base64UrlEncode($signature),
        ];
    }

    /**
     * Sign a client-compatible license document envelope.
     *
     * @param  array<string,mixed>  $payload
     * @return array{
     *   schema_version:int,
     *   payload:array<string,mixed>,
     *   signature:string
     * }
     */
    public function signDocument(array $payload): array
    {
        $signedContent = [
            'schema_version' => 1,
            'payload' => $payload,
        ];

        try {
            $canonical = $this->canonicalJson->encode($signedContent);
            $signature = sodium_crypto_sign_detached(
                $canonical,
                $this->privateKey(),
            );
        } catch (JsonException $exception) {
            throw new LicenseSigningException(
                'Could not encode the signed license document.',
                previous: $exception,
            );
        } catch (SodiumException $exception) {
            throw new LicenseSigningException(
                'Could not sign the license document.',
                previous: $exception,
            );
        }

        return [
            ...$signedContent,
            'signature' => base64_encode($signature),
        ];
    }

    /**
     * Sign a key-identified v2 envelope without changing the offline v1 format.
     *
     * @param  array<string,mixed>  $payload
     * @return array{
     *   schema_version:int,
     *   key_id:string,
     *   payload:array<string,mixed>,
     *   signature:string
     * }
     */
    public function signV2Envelope(array $payload): array
    {
        $signedContent = [
            'schema_version' => 1,
            'key_id' => $this->keyId(),
            'payload' => $payload,
        ];

        try {
            $signature = sodium_crypto_sign_detached(
                $this->canonicalJson->encode($signedContent),
                $this->privateKey(),
            );
        } catch (JsonException $exception) {
            throw new LicenseSigningException(
                'Could not encode the signed v2 envelope.',
                previous: $exception,
            );
        } catch (SodiumException $exception) {
            throw new LicenseSigningException(
                'Could not sign the v2 envelope.',
                previous: $exception,
            );
        }

        return [
            ...$signedContent,
            'signature' => base64_encode($signature),
        ];
    }

    public function verify(
        string $payload,
        string $signature,
        ?CarbonInterface $now = null,
    ): array {
        $decodedSignature =
            $this->base64UrlDecode($signature);

        if (
            $decodedSignature === false
            || strlen($decodedSignature)
                !== SODIUM_CRYPTO_SIGN_BYTES
        ) {
            throw new InvalidLicenseLeaseException(
                'LEASE_INVALID',
                'توقيع Lease غير صالح.',
            );
        }

        try {
            $valid = sodium_crypto_sign_verify_detached(
                $decodedSignature,
                $payload,
                $this->publicKey(),
            );
        } catch (SodiumException $exception) {
            throw new LicenseSigningException(
                'Could not verify the license lease.',
                previous: $exception,
            );
        }

        if (! $valid) {
            throw new InvalidLicenseLeaseException(
                'LEASE_INVALID',
                'توقيع Lease غير صالح.',
            );
        }

        $decodedPayload =
            $this->base64UrlDecode($payload);

        if ($decodedPayload === false) {
            throw new InvalidLicenseLeaseException(
                'LEASE_INVALID',
                'بيانات Lease غير صالحة.',
            );
        }

        try {
            $claims = json_decode(
                $decodedPayload,
                true,
                flags: JSON_THROW_ON_ERROR,
            );
        } catch (JsonException $exception) {
            throw new InvalidLicenseLeaseException(
                'LEASE_INVALID',
                'بيانات Lease غير صالحة.',
            );
        }

        if (! is_array($claims)) {
            throw new InvalidLicenseLeaseException(
                'LEASE_INVALID',
                'بيانات Lease غير صالحة.',
            );
        }

        foreach ([
            'schema_version',
            'issuer',
            'key_id',
            'installation_id',
            'license_id',
            'product_code',
            'issued_at',
            'valid_until',
        ] as $requiredClaim) {
            if (
                ! array_key_exists($requiredClaim, $claims)
                || $claims[$requiredClaim] === ''
                || $claims[$requiredClaim] === null
            ) {
                throw new InvalidLicenseLeaseException(
                    'LEASE_INVALID',
                    'بيانات Lease غير مكتملة.',
                );
            }
        }

        if ((int) $claims['schema_version'] !== 1) {
            throw new InvalidLicenseLeaseException(
                'LEASE_INVALID',
                'إصدار Lease غير مدعوم.',
            );
        }

        if (! hash_equals(
            (string) config(
                'license.lease.issuer',
                'decor-office-license-server',
            ),
            (string) $claims['issuer'],
        )) {
            throw new InvalidLicenseLeaseException(
                'LEASE_INVALID',
                'جهة إصدار Lease غير صحيحة.',
            );
        }

        if (! hash_equals(
            $this->keyId(),
            (string) $claims['key_id'],
        )) {
            throw new InvalidLicenseLeaseException(
                'LEASE_KEY_UNKNOWN',
                'مفتاح توقيع Lease غير معروف.',
            );
        }

        try {
            $issuedAt = CarbonImmutable::parse(
                (string) $claims['issued_at'],
            )->utc();
            $validUntil = CarbonImmutable::parse(
                (string) $claims['valid_until'],
            )->utc();
        } catch (\Throwable $exception) {
            throw new InvalidLicenseLeaseException(
                'LEASE_INVALID',
                'تواريخ Lease غير صالحة.',
            );
        }

        if ($validUntil->lessThanOrEqualTo($issuedAt)) {
            throw new InvalidLicenseLeaseException(
                'LEASE_INVALID',
                'مدة Lease غير صالحة.',
            );
        }

        $now = $now === null
            ? CarbonImmutable::now('UTC')
            : CarbonImmutable::instance($now)->utc();

        if ($now->greaterThan($validUntil)) {
            throw new InvalidLicenseLeaseException(
                'LEASE_EXPIRED',
                'انتهت صلاحية Lease.',
            );
        }

        return $claims;
    }

    public function keyId(): string
    {
        return 'ed25519:'.substr(
            hash('sha256', $this->publicKey()),
            0,
            24,
        );
    }

    public function publicKeyBase64(): string
    {
        return base64_encode($this->publicKey());
    }

    private function resolveValidUntil(
        License $license,
        CarbonImmutable $issuedAt,
    ): CarbonImmutable {
        $days = max(
            1,
            (int) config('license.lease.days', 14),
        );

        $validUntil = $issuedAt->addDays($days);

        if (
            $license->status !== License::STATUS_GRACE
            && $license->license_model === License::MODEL_SUBSCRIPTION
            && $license->expires_at !== null
        ) {
            $expiresAt = CarbonImmutable::instance(
                $license->expires_at,
            )->utc();

            if ($expiresAt->lessThan($validUntil)) {
                $validUntil = $expiresAt;
            }
        }

        if (
            $license->status === License::STATUS_GRACE
            && $license->grace_ends_at !== null
        ) {
            $graceEndsAt = CarbonImmutable::instance(
                $license->grace_ends_at,
            )->utc();

            if ($graceEndsAt->lessThan($validUntil)) {
                $validUntil = $graceEndsAt;
            }
        }

        if ($validUntil->lessThanOrEqualTo($issuedAt)) {
            throw new LicenseSigningException(
                'The calculated license lease validity is not usable.',
            );
        }

        return $validUntil;
    }

    private function privateKey(): string
    {
        $path = (string) config(
            'license.signing.private_key_path',
        );

        if ($path === '' || ! is_file($path)) {
            throw new LicenseSigningException(
                'The license signing private key is unavailable.',
            );
        }

        $encoded = file_get_contents($path);

        if ($encoded === false) {
            throw new LicenseSigningException(
                'The license signing private key could not be read.',
            );
        }

        $key = base64_decode(trim($encoded), true);

        if (
            $key === false
            || strlen($key) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES
        ) {
            throw new LicenseSigningException(
                'The license signing private key is invalid.',
            );
        }

        return $key;
    }

    private function publicKey(): string
    {
        $path = (string) config(
            'license.signing.public_key_path',
        );

        if ($path !== '' && is_file($path)) {
            $encoded = file_get_contents($path);

            if ($encoded === false) {
                throw new LicenseSigningException(
                    'The license signing public key could not be read.',
                );
            }

            $key = base64_decode(trim($encoded), true);

            if (
                $key === false
                || strlen($key)
                    !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
            ) {
                throw new LicenseSigningException(
                    'The license signing public key is invalid.',
                );
            }

            return $key;
        }

        try {
            return sodium_crypto_sign_publickey_from_secretkey(
                $this->privateKey(),
            );
        } catch (SodiumException $exception) {
            throw new LicenseSigningException(
                'The license signing public key could not be derived.',
                previous: $exception,
            );
        }
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(
            strtr(base64_encode($value), '+/', '-_'),
            '=',
        );
    }

    private function base64UrlDecode(
        string $value,
    ): string|false {
        $padding = strlen($value) % 4;

        if ($padding !== 0) {
            $value .= str_repeat('=', 4 - $padding);
        }

        return base64_decode(
            strtr($value, '-_', '+/'),
            true,
        );
    }
}
