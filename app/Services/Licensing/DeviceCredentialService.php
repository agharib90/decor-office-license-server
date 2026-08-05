<?php

namespace App\Services\Licensing;

use App\Exceptions\CommercialLicenseException;
use App\Models\LicenseDeviceCredential;
use App\Models\LicenseInstallation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use JsonException;
use SodiumException;
use Throwable;

class DeviceCredentialService
{
    /**
     * @return array{
     *   credential:LicenseDeviceCredential,
     *   delivery:array<string,mixed>
     * }
     */
    public function issue(
        LicenseInstallation $installation,
        string $encodedPublicKey,
        string $deviceFingerprint,
        ?string $deviceKeyId,
    ): array {
        $publicKey = base64_decode($encodedPublicKey, true);

        if (
            $publicKey === false
            || strlen($publicKey) !== SODIUM_CRYPTO_BOX_PUBLICKEYBYTES
        ) {
            throw new CommercialLicenseException(
                'DEVICE_PUBLIC_KEY_INVALID',
                'The device public key is invalid.',
                422,
                fields: ['device_public_key' => ['Invalid X25519 public key.']],
            );
        }

        $issuedAt = CarbonImmutable::now('UTC');
        $ttlDays = max(
            0,
            (int) config('license.v2.credential_ttl_days', 0),
        );
        $expiresAt = $ttlDays === 0
            ? null
            : $issuedAt->addDays($ttlDays);
        $rawCredential = random_bytes(32);
        $credentialId = (string) Str::uuid();

        $credential = $installation->credentials()->create([
            'credential_id' => $credentialId,
            'credential_hash' => $this->hash($rawCredential),
            'credential_ciphertext' => Crypt::encryptString(
                base64_encode($rawCredential),
            ),
            'credential_status' => LicenseDeviceCredential::STATUS_ACTIVE,
            'issued_at' => $issuedAt,
            'expires_at' => $expiresAt,
            'device_fingerprint' => $deviceFingerprint,
            'device_public_key' => $encodedPublicKey,
            'device_key_id' => $deviceKeyId,
        ]);

        try {
            $plaintext = json_encode([
                'schema_version' => 1,
                'credential_id' => $credentialId,
                'credential' => base64_encode($rawCredential),
                'installation_id' => $installation->installation_id,
                'issued_at' => $issuedAt->toIso8601String(),
                'expires_at' => $expiresAt?->toIso8601String(),
            ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $sealed = sodium_crypto_box_seal($plaintext, $publicKey);
        } catch (JsonException|SodiumException $exception) {
            throw new CommercialLicenseException(
                'CREDENTIAL_DELIVERY_FAILED',
                'The device credential could not be encrypted.',
                503,
                true,
            );
        } finally {
            sodium_memzero($rawCredential);
        }

        return [
            'credential' => $credential,
            'delivery' => [
                'algorithm' => 'X25519-SealedBox',
                'recipient_key_id' => $deviceKeyId,
                'ciphertext' => base64_encode($sealed),
            ],
        ];
    }

    public function secret(LicenseDeviceCredential $credential): string
    {
        try {
            $encoded = Crypt::decryptString(
                $credential->credential_ciphertext,
            );
        } catch (Throwable) {
            throw new CommercialLicenseException(
                'CREDENTIAL_UNAVAILABLE',
                'The device credential is unavailable.',
                503,
                true,
            );
        }

        $secret = base64_decode($encoded, true);

        if (
            $secret === false
            || strlen($secret) !== 32
            || ! hash_equals(
                $credential->credential_hash,
                $this->hash($secret),
            )
        ) {
            throw new CommercialLicenseException(
                'CREDENTIAL_UNAVAILABLE',
                'The device credential is unavailable.',
                503,
                true,
            );
        }

        return $secret;
    }

    public function revokeActive(
        LicenseInstallation $installation,
        ?CarbonImmutable $at = null,
    ): int {
        $at ??= CarbonImmutable::now('UTC');

        return $installation->credentials()
            ->where(
                'credential_status',
                LicenseDeviceCredential::STATUS_ACTIVE,
            )
            ->update([
                'credential_status' => LicenseDeviceCredential::STATUS_REVOKED,
                'revoked_at' => $at,
                'updated_at' => $at,
            ]);
    }

    private function hash(string $secret): string
    {
        return hash_hmac('sha256', $secret, $this->pepper());
    }

    private function pepper(): string
    {
        return hash(
            'sha256',
            'decor-office-device-credential-v2|'.(string) config('app.key'),
            true,
        );
    }
}
