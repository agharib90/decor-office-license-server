<?php

namespace App\Services\Licensing;

use App\Exceptions\LicenseSigningException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

class SigningKeyRegistry
{
    /** @return array<string,mixed> */
    public function active(): array
    {
        $eligible = array_filter($this->all(), function (array $key): bool {
            $now = CarbonImmutable::now('UTC');

            return ($key['purpose'] ?? null) === 'signing'
                && ($key['algorithm'] ?? null) === 'Ed25519'
                && ($key['status'] ?? null) === 'active'
                && empty($key['revoked_at'])
                && (empty($key['active_from']) || CarbonImmutable::parse($key['active_from'])->lessThanOrEqualTo($now))
                && (empty($key['retire_at']) || CarbonImmutable::parse($key['retire_at'])->isFuture());
        });
        usort($eligible, static fn (array $left, array $right): int => strcmp(
            (string) ($right['active_from'] ?? ''),
            (string) ($left['active_from'] ?? ''),
        ));

        if ($eligible === []) {
            throw new LicenseSigningException('No active licensing signing key is configured.');
        }

        return array_values($eligible)[0];
    }

    /** @return list<array<string,mixed>> */
    public function all(): array
    {
        $configured = config('license.keys', []);
        $keys = is_array($configured) ? array_values(array_filter($configured, 'is_array')) : [];

        if ($keys === []) {
            $keys[] = [
                'key_id' => null,
                'purpose' => 'signing',
                'algorithm' => 'Ed25519',
                'public_key_path' => config('license.signing.public_key_path'),
                'private_key_reference' => config('license.signing.private_key_path'),
                'active_from' => null,
                'retire_at' => null,
                'revoked_at' => null,
                'status' => 'active',
            ];
        }

        $state = $this->state();
        foreach ($keys as &$key) {
            $key['key_id'] = $key['key_id'] ?? $this->deriveKeyId($this->publicKey($key));
            if (is_array($state[$key['key_id']] ?? null)) {
                $key = array_merge($key, $state[$key['key_id']]);
            }
        }

        return $keys;
    }

    public function keyId(?array $key = null): string
    {
        $key ??= $this->active();

        return (string) ($key['key_id'] ?? $this->deriveKeyId($this->publicKey($key)));
    }

    public function privateKey(?array $key = null): string
    {
        $key ??= $this->active();
        $path = (string) ($key['private_key_reference'] ?? '');

        return $this->readKey($path, SODIUM_CRYPTO_SIGN_SECRETKEYBYTES, 'private');
    }

    public function publicKey(?array $key = null): string
    {
        $key ??= $this->active();
        $path = (string) ($key['public_key_path'] ?? '');

        if ($path !== '' && is_file($path)) {
            return $this->readKey($path, SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES, 'public');
        }

        try {
            return sodium_crypto_sign_publickey_from_secretkey($this->privateKey($key));
        } catch (\Throwable $exception) {
            throw new LicenseSigningException('The signing public key could not be derived.', previous: $exception);
        }
    }

    /** @param array<string,mixed> $changes */
    public function persistState(string $keyId, array $changes): void
    {
        $known = collect($this->all())->contains(fn (array $key): bool => hash_equals($this->keyId($key), $keyId));
        if (! $known) {
            throw new LicenseSigningException('The signing key ID is unknown.');
        }
        $state = $this->state();
        $state[$keyId] = array_merge($state[$keyId] ?? [], $changes);
        Storage::disk('local')->put(
            (string) config('license.key_registry_state_file', 'private/license-key-registry.json'),
            json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL,
        );
    }

    /** @return array<string,array<string,mixed>> */
    private function state(): array
    {
        $path = (string) config('license.key_registry_state_file', 'private/license-key-registry.json');
        if (! Storage::disk('local')->exists($path)) {
            return [];
        }
        $decoded = json_decode(Storage::disk('local')->get($path), true);

        return is_array($decoded) ? $decoded : [];
    }

    private function readKey(string $path, int $bytes, string $label): string
    {
        if ($path === '' || ! is_file($path)) {
            throw new LicenseSigningException("The signing {$label} key is unavailable.");
        }
        $decoded = base64_decode(trim((string) file_get_contents($path)), true);
        if ($decoded === false || strlen($decoded) !== $bytes) {
            throw new LicenseSigningException("The signing {$label} key is invalid.");
        }

        return $decoded;
    }

    private function deriveKeyId(string $publicKey): string
    {
        return 'ed25519:'.substr(hash('sha256', $publicKey), 0, 24);
    }
}
