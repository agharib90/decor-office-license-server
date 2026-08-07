<?php

namespace App\Services\Licensing;

use App\Exceptions\OfflineActivationException;
use App\Models\License;
use Carbon\CarbonImmutable;
use JsonException;
use SodiumException;
use Throwable;

class OfflineActivationCipher
{
    public const ACTIVATION_REQUEST_FORMAT =
        'decor-office-activation-request';

    public const LICENSE_FILE_FORMAT =
        'decor-office-license';

    public const ALGORITHM = 'X25519-SealedBox';

    public function __construct(
        private readonly HardwareIdentityEvidence $hardwareIdentity,
    ) {}

    public function decryptActivationRequest(
        array|string $envelope,
    ): array {
        $envelope = $this->decodeEnvelope($envelope);

        $this->assertEnvelope(
            $envelope,
            self::ACTIVATION_REQUEST_FORMAT,
        );

        $recipientKeyId = (string) $envelope['recipient_key_id'];
        $ciphertext = $this->base64UrlDecode(
            (string) $envelope['ciphertext'],
        );

        if ($ciphertext === false) {
            throw $this->invalidFile(
                'ملف طلب التفعيل المشفّر غير صالح.',
            );
        }

        try {
            $plaintext = sodium_crypto_box_seal_open(
                $ciphertext,
                $this->serverKeyPairForRecipient(
                    $recipientKeyId,
                ),
            );
        } catch (SodiumException $exception) {
            throw new OfflineActivationException(
                'OFFLINE_ENCRYPTION_UNAVAILABLE',
                'تعذّر فك تشفير طلب التفعيل.',
                $exception,
            );
        }

        if ($plaintext === false) {
            throw $this->invalidFile(
                'تعذّر التحقق من طلب التفعيل المشفّر.',
            );
        }

        $payload = $this->decodeJsonObject(
            $plaintext,
            'ملف طلب التفعيل لا يحتوي على بيانات صالحة.',
        );

        $this->assertActivationRequestPayload($payload);

        if (array_key_exists('hardware_identity', $payload)) {
            try {
                $payload['hardware_identity'] = $this->hardwareIdentity
                    ->normalize($payload['hardware_identity']);
            } catch (\InvalidArgumentException $exception) {
                throw $this->invalidFile($exception->getMessage());
            }
        }

        return $payload;
    }

    public function encryptLicensePackage(
        array $payload,
        string $recipientPublicKeyBase64,
    ): array {
        $this->assertLicensePayload($payload);

        $recipientPublicKey = base64_decode(
            trim($recipientPublicKeyBase64),
            true,
        );

        if (
            $recipientPublicKey === false
            || strlen($recipientPublicKey)
                !== SODIUM_CRYPTO_BOX_PUBLICKEYBYTES
        ) {
            throw new OfflineActivationException(
                'RECIPIENT_KEY_INVALID',
                'المفتاح العام الخاص بالتثبيت غير صالح.',
            );
        }

        try {
            $plaintext = json_encode(
                $payload,
                JSON_THROW_ON_ERROR
                | JSON_UNESCAPED_SLASHES
                | JSON_UNESCAPED_UNICODE,
            );

            $ciphertext = sodium_crypto_box_seal(
                $plaintext,
                $recipientPublicKey,
            );
        } catch (JsonException $exception) {
            throw new OfflineActivationException(
                'OFFLINE_PAYLOAD_INVALID',
                'تعذّر تجهيز ملف الرخصة.',
                $exception,
            );
        } catch (SodiumException $exception) {
            throw new OfflineActivationException(
                'OFFLINE_ENCRYPTION_UNAVAILABLE',
                'تعذّر تشفير ملف الرخصة.',
                $exception,
            );
        }

        return [
            'format' => self::LICENSE_FILE_FORMAT,
            'version' => $this->formatVersion(),
            'algorithm' => self::ALGORITHM,
            'recipient_key_id' => $this->recipientKeyId($recipientPublicKey),
            'ciphertext' => $this->base64UrlEncode($ciphertext),
        ];
    }

    public function keyId(): string
    {
        return 'x25519:'.substr(
            hash('sha256', $this->publicKey()),
            0,
            24,
        );
    }

    public function publicKeyBase64(): string
    {
        return base64_encode($this->publicKey());
    }

    public function recipientKeyIdFromBase64(
        string $publicKeyBase64,
    ): string {
        $publicKey = base64_decode(
            trim($publicKeyBase64),
            true,
        );

        if (
            $publicKey === false
            || strlen($publicKey)
                !== SODIUM_CRYPTO_BOX_PUBLICKEYBYTES
        ) {
            throw new OfflineActivationException(
                'RECIPIENT_KEY_INVALID',
                'المفتاح العام الخاص بالتثبيت غير صالح.',
            );
        }

        return $this->recipientKeyId($publicKey);
    }

    private function decodeEnvelope(
        array|string $envelope,
    ): array {
        if (is_array($envelope)) {
            return $envelope;
        }

        return $this->decodeJsonObject(
            $envelope,
            'غلاف ملف التفعيل غير صالح.',
        );
    }

    private function decodeJsonObject(
        string $json,
        string $message,
    ): array {
        try {
            $decoded = json_decode(
                $json,
                true,
                512,
                JSON_THROW_ON_ERROR,
            );
        } catch (JsonException $exception) {
            throw new OfflineActivationException(
                'OFFLINE_FILE_INVALID',
                $message,
                $exception,
            );
        }

        if (! is_array($decoded)) {
            throw $this->invalidFile($message);
        }

        return $decoded;
    }

    private function assertEnvelope(
        array $envelope,
        string $expectedFormat,
    ): void {
        foreach ([
            'format',
            'version',
            'algorithm',
            'recipient_key_id',
            'ciphertext',
        ] as $field) {
            if (
                ! array_key_exists($field, $envelope)
                || $envelope[$field] === ''
                || $envelope[$field] === null
            ) {
                throw $this->invalidFile(
                    'غلاف ملف التفعيل غير مكتمل.',
                );
            }
        }

        if (! hash_equals(
            $expectedFormat,
            (string) $envelope['format'],
        )) {
            throw $this->invalidFile(
                'نوع ملف التفعيل غير مدعوم.',
            );
        }

        if (
            (int) $envelope['version']
            !== $this->formatVersion()
        ) {
            throw $this->invalidFile(
                'إصدار ملف التفعيل غير مدعوم.',
            );
        }

        if (! hash_equals(
            self::ALGORITHM,
            (string) $envelope['algorithm'],
        )) {
            throw $this->invalidFile(
                'خوارزمية تشفير ملف التفعيل غير مدعومة.',
            );
        }

    }

    private function assertActivationRequestPayload(
        array $payload,
    ): void {
        foreach ([
            'schema_version',
            'request_id',
            'installation_id',
            'product_code',
            'deployment_mode',
            'device_fingerprint',
            'device_public_key',
            'generated_at',
        ] as $field) {
            if (
                ! array_key_exists($field, $payload)
                || $payload[$field] === ''
                || $payload[$field] === null
            ) {
                throw $this->invalidFile(
                    'بيانات طلب التفعيل غير مكتملة.',
                );
            }
        }

        if ((int) $payload['schema_version'] !== 1) {
            throw $this->invalidFile(
                'إصدار بيانات طلب التفعيل غير مدعوم.',
            );
        }

        if (
            ! $this->isUuid((string) $payload['request_id'])
            || ! $this->isUuid(
                (string) $payload['installation_id'],
            )
        ) {
            throw $this->invalidFile(
                'معرّفات طلب التفعيل غير صالحة.',
            );
        }

        if (
            ! is_string($payload['product_code'])
            || strlen($payload['product_code']) > 80
        ) {
            throw $this->invalidFile(
                'كود المنتج داخل طلب التفعيل غير صالح.',
            );
        }

        if (! in_array(
            (string) $payload['deployment_mode'],
            License::deploymentModes(),
            true,
        )) {
            throw $this->invalidFile(
                'نوع تشغيل طلب التفعيل غير مدعوم.',
            );
        }

        if (! preg_match(
            '/\A[a-f0-9]{64}\z/i',
            (string) $payload['device_fingerprint'],
        )) {
            throw $this->invalidFile(
                'بصمة الجهاز داخل طلب التفعيل غير صالحة.',
            );
        }

        $devicePublicKey = base64_decode(
            trim((string) $payload['device_public_key']),
            true,
        );

        if (
            $devicePublicKey === false
            || strlen($devicePublicKey)
                !== SODIUM_CRYPTO_BOX_PUBLICKEYBYTES
        ) {
            throw $this->invalidFile(
                'مفتاح التثبيت داخل طلب التفعيل غير صالح.',
            );
        }

        try {
            CarbonImmutable::parse(
                (string) $payload['generated_at'],
            );
        } catch (Throwable $exception) {
            throw new OfflineActivationException(
                'OFFLINE_FILE_INVALID',
                'تاريخ إنشاء طلب التفعيل غير صالح.',
                $exception,
            );
        }

        foreach ([
            'machine_name' => 255,
            'application_version' => 80,
        ] as $field => $maximumLength) {
            if (
                array_key_exists($field, $payload)
                && $payload[$field] !== null
                && (
                    ! is_string($payload[$field])
                    || strlen($payload[$field])
                        > $maximumLength
                )
            ) {
                throw $this->invalidFile(
                    'بيانات الجهاز داخل طلب التفعيل غير صالحة.',
                );
            }
        }
    }

    private function assertLicensePayload(
        array $payload,
    ): void {
        foreach ([
            'schema_version',
            'license_id',
            'installation_id',
            'product_code',
            'deployment_mode',
            'device_fingerprint',
            'issued_at',
        ] as $field) {
            if (
                ! array_key_exists($field, $payload)
                || $payload[$field] === ''
                || $payload[$field] === null
            ) {
                throw new OfflineActivationException(
                    'OFFLINE_PAYLOAD_INVALID',
                    'بيانات ملف الرخصة غير مكتملة.',
                );
            }
        }

        $schemaVersion = (int) $payload['schema_version'];

        if (! in_array($schemaVersion, [1, 2], true)) {
            throw new OfflineActivationException(
                'OFFLINE_PAYLOAD_INVALID',
                'إصدار بيانات ملف الرخصة غير مدعوم.',
            );
        }

        if ($schemaVersion === 2) {
            foreach ([
                'artifact_revision',
                'device_key_id',
                'signed_license',
            ] as $field) {
                if (
                    ! array_key_exists($field, $payload)
                    || $payload[$field] === ''
                    || $payload[$field] === null
                ) {
                    throw new OfflineActivationException(
                        'OFFLINE_PAYLOAD_INVALID',
                        'بيانات سلطة التشغيل داخل ملف الرخصة غير مكتملة.',
                    );
                }
            }

            if (
                ! is_int($payload['artifact_revision'])
                || $payload['artifact_revision'] < 1
            ) {
                throw new OfflineActivationException(
                    'OFFLINE_PAYLOAD_INVALID',
                    'مراجعة ملف الرخصة غير صالحة.',
                );
            }

            if (
                ! is_string($payload['device_key_id'])
                || trim($payload['device_key_id']) === ''
                || strlen($payload['device_key_id']) > 80
            ) {
                throw new OfflineActivationException(
                    'OFFLINE_PAYLOAD_INVALID',
                    'معرّف مفتاح التثبيت داخل ملف الرخصة غير صالح.',
                );
            }

            $signedLicense = $payload['signed_license'];

            if (
                ! is_array($signedLicense)
                || array_is_list($signedLicense)
                || ! is_array($signedLicense['payload'] ?? null)
                || ! is_string($signedLicense['signature'] ?? null)
                || trim($signedLicense['signature']) === ''
            ) {
                throw new OfflineActivationException(
                    'OFFLINE_PAYLOAD_INVALID',
                    'مستند الترخيص الموقّع داخل الملف غير صالح.',
                );
            }

            $licenseModel = strtolower(trim((string) (
                $signedLicense['payload']['license_model']
                    ?? License::MODEL_SUBSCRIPTION
            )));

            if (! in_array(
                $licenseModel,
                [
                    License::MODEL_SUBSCRIPTION,
                    License::MODEL_PERPETUAL,
                ],
                true,
            )) {
                throw new OfflineActivationException(
                    'OFFLINE_PAYLOAD_INVALID',
                    'نموذج الترخيص داخل الملف غير مدعوم.',
                );
            }

            $signedLease = $payload['signed_lease'] ?? null;

            if (
                $licenseModel !== License::MODEL_PERPETUAL
                && ! is_array($signedLease)
            ) {
                throw new OfflineActivationException(
                    'OFFLINE_PAYLOAD_INVALID',
                    'ملف الاشتراك لا يحتوي على تصريح تشغيل موقّع.',
                );
            }

            if (
                $licenseModel === License::MODEL_PERPETUAL
                && $signedLease !== null
            ) {
                throw new OfflineActivationException(
                    'OFFLINE_PAYLOAD_INVALID',
                    'الترخيص الدائم يجب أن يكون ملف ترخيص فقط دون Lease.',
                );
            }

            if ($signedLease !== null && (
                ! is_array($signedLease)
                || array_is_list($signedLease)
                || ! is_array($signedLease['payload'] ?? null)
                || ! is_string($signedLease['signature'] ?? null)
                || trim($signedLease['signature']) === ''
            )) {
                throw new OfflineActivationException(
                    'OFFLINE_PAYLOAD_INVALID',
                    'تصريح التشغيل الموقّع داخل الملف غير صالح.',
                );
            }
        }

        if (
            ! $this->isUuid((string) $payload['license_id'])
            || ! $this->isUuid(
                (string) $payload['installation_id'],
            )
        ) {
            throw new OfflineActivationException(
                'OFFLINE_PAYLOAD_INVALID',
                'معرّفات ملف الرخصة غير صالحة.',
            );
        }

        if (! in_array(
            (string) $payload['deployment_mode'],
            License::deploymentModes(),
            true,
        )) {
            throw new OfflineActivationException(
                'OFFLINE_PAYLOAD_INVALID',
                'نوع تشغيل ملف الرخصة غير مدعوم.',
            );
        }

        if (! preg_match(
            '/\A[a-f0-9]{64}\z/i',
            (string) $payload['device_fingerprint'],
        )) {
            throw new OfflineActivationException(
                'OFFLINE_PAYLOAD_INVALID',
                'بصمة الجهاز داخل ملف الرخصة غير صالحة.',
            );
        }
    }

    private function serverKeyPair(): string
    {
        try {
            return sodium_crypto_box_keypair_from_secretkey_and_publickey(
                $this->privateKey(),
                $this->publicKey(),
            );
        } catch (SodiumException $exception) {
            throw new OfflineActivationException(
                'OFFLINE_ENCRYPTION_UNAVAILABLE',
                'تعذّر تجهيز مفتاح فك التشفير.',
                $exception,
            );
        }
    }

    private function serverKeyPairForRecipient(
        string $recipientKeyId,
    ): string {
        if (hash_equals($this->keyId(), $recipientKeyId)) {
            return $this->serverKeyPair();
        }

        foreach ((array) config(
            'license.offline.encryption.keys',
            [],
        ) as $key) {
            if (
                ! is_array($key)
                || ! in_array(
                    (string) ($key['status'] ?? ''),
                    ['active', 'retiring'],
                    true,
                )
                || ! empty($key['revoked_at'])
            ) {
                continue;
            }

            $publicKey = $this->readKey(
                (string) ($key['public_key_path'] ?? ''),
                SODIUM_CRYPTO_BOX_PUBLICKEYBYTES,
                'العام',
            );
            $configuredKeyId = (string) (
                $key['key_id'] ?? $this->serverKeyId($publicKey)
            );

            if (! hash_equals($configuredKeyId, $recipientKeyId)) {
                continue;
            }

            if (! hash_equals(
                $this->serverKeyId($publicKey),
                $configuredKeyId,
            )) {
                throw new OfflineActivationException(
                    'OFFLINE_ENCRYPTION_UNAVAILABLE',
                    'معرّف مفتاح تشفير التفعيل لا يطابق المفتاح العام.',
                );
            }

            $privateKey = $this->readKey(
                (string) ($key['private_key_path'] ?? ''),
                SODIUM_CRYPTO_BOX_SECRETKEYBYTES,
                'الخاص',
            );

            try {
                $derived = sodium_crypto_box_publickey_from_secretkey(
                    $privateKey,
                );

                if (! hash_equals($derived, $publicKey)) {
                    throw new OfflineActivationException(
                        'OFFLINE_ENCRYPTION_UNAVAILABLE',
                        'زوج مفاتيح تشفير التفعيل غير متطابق.',
                    );
                }

                return sodium_crypto_box_keypair_from_secretkey_and_publickey(
                    $privateKey,
                    $publicKey,
                );
            } catch (SodiumException $exception) {
                throw new OfflineActivationException(
                    'OFFLINE_ENCRYPTION_UNAVAILABLE',
                    'تعذّر تجهيز مفتاح فك التشفير.',
                    $exception,
                );
            }
        }

        throw new OfflineActivationException(
            'OFFLINE_KEY_MISMATCH',
            'ملف التفعيل موجّه إلى مفتاح خادم آخر.',
        );
    }

    private function serverKeyId(string $publicKey): string
    {
        return 'x25519:'.substr(
            hash('sha256', $publicKey),
            0,
            24,
        );
    }

    private function privateKey(): string
    {
        return $this->readKey(
            (string) config(
                'license.offline.encryption.private_key_path',
            ),
            SODIUM_CRYPTO_BOX_SECRETKEYBYTES,
            'الخاص',
        );
    }

    private function publicKey(): string
    {
        $publicKey = $this->readKey(
            (string) config(
                'license.offline.encryption.public_key_path',
            ),
            SODIUM_CRYPTO_BOX_PUBLICKEYBYTES,
            'العام',
        );

        try {
            $derived = sodium_crypto_box_publickey_from_secretkey(
                $this->privateKey(),
            );
        } catch (SodiumException $exception) {
            throw new OfflineActivationException(
                'OFFLINE_ENCRYPTION_UNAVAILABLE',
                'تعذّر اشتقاق مفتاح التشفير العام.',
                $exception,
            );
        }

        if (! hash_equals($derived, $publicKey)) {
            throw new OfflineActivationException(
                'OFFLINE_ENCRYPTION_UNAVAILABLE',
                'زوج مفاتيح تشفير التفعيل غير متطابق.',
            );
        }

        return $publicKey;
    }

    private function readKey(
        string $path,
        int $expectedBytes,
        string $label,
    ): string {
        if ($path === '' || ! is_file($path)) {
            throw new OfflineActivationException(
                'OFFLINE_ENCRYPTION_UNAVAILABLE',
                "مفتاح تشفير التفعيل {$label} غير متاح.",
            );
        }

        $encoded = file_get_contents($path);

        if ($encoded === false) {
            throw new OfflineActivationException(
                'OFFLINE_ENCRYPTION_UNAVAILABLE',
                "تعذّرت قراءة مفتاح تشفير التفعيل {$label}.",
            );
        }

        $key = base64_decode(trim($encoded), true);

        if (
            $key === false
            || strlen($key) !== $expectedBytes
        ) {
            throw new OfflineActivationException(
                'OFFLINE_ENCRYPTION_UNAVAILABLE',
                "مفتاح تشفير التفعيل {$label} غير صالح.",
            );
        }

        return $key;
    }

    private function recipientKeyId(
        string $publicKey,
    ): string {
        return 'installation:'.substr(
            hash('sha256', $publicKey),
            0,
            24,
        );
    }

    private function formatVersion(): int
    {
        return max(
            1,
            (int) config(
                'license.offline.format_version',
                1,
            ),
        );
    }

    private function isUuid(string $value): bool
    {
        return preg_match(
            '/\A[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i',
            $value,
        ) === 1;
    }

    private function invalidFile(
        string $message,
    ): OfflineActivationException {
        return new OfflineActivationException(
            'OFFLINE_FILE_INVALID',
            $message,
        );
    }

    private function base64UrlEncode(
        string $value,
    ): string {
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
