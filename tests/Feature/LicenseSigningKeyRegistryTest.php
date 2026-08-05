<?php

namespace Tests\Feature;

use App\Services\Licensing\LicenseLeaseSigner;
use App\Services\Licensing\SigningKeyRegistry;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LicenseSigningKeyRegistryTest extends TestCase
{
    private array $paths = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->paths = [$this->key('old'), $this->key('new')];
        config([
            'license.keys' => [
                $this->entry($this->paths[0], 'prepared', now()->subDay()->toIso8601String()),
                $this->entry($this->paths[1], 'active', now()->toIso8601String()),
            ],
            'license.key_registry_state_file' => 'private/test-key-registry.json',
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->paths as $paths) {
            @unlink($paths['private']);
            @unlink($paths['public']);
            @rmdir(dirname($paths['private']));
        }
        parent::tearDown();
    }

    public function test_new_envelopes_use_current_active_key_during_overlap(): void
    {
        $registry = app(SigningKeyRegistry::class);
        $envelope = app(LicenseLeaseSigner::class)->signV2Envelope(['value' => 'rotation']);

        $this->assertSame($registry->keyId($registry->active()), $envelope['key_id']);
        $this->assertSame($registry->keyId($this->entry($this->paths[1], 'active', null)), $envelope['key_id']);
    }

    public function test_commands_are_dry_run_by_default_and_missing_material_fails_safely(): void
    {
        $activeId = app(SigningKeyRegistry::class)->keyId();
        $this->artisan('license:keys', ['action' => 'retire', 'key_id' => $activeId])
            ->expectsOutputToContain('Dry run')
            ->assertSuccessful();
        Storage::disk('local')->assertMissing('private/test-key-registry.json');
        @unlink($this->paths[1]['private']);
        $this->expectException(\RuntimeException::class);
        app(LicenseLeaseSigner::class)->signV2Envelope(['value' => 'missing']);
    }

    private function key(string $name): array
    {
        $directory = storage_path('framework/testing/key-registry-'.$name.'-'.uniqid());
        mkdir($directory, 0700, true);
        $pair = sodium_crypto_sign_keypair();
        $paths = ['private' => $directory.'/private.key', 'public' => $directory.'/public.key'];
        file_put_contents($paths['private'], base64_encode(sodium_crypto_sign_secretkey($pair)));
        file_put_contents($paths['public'], base64_encode(sodium_crypto_sign_publickey($pair)));

        return $paths;
    }

    private function entry(array $paths, string $status, ?string $activeFrom): array
    {
        return [
            'key_id' => null, 'purpose' => 'signing', 'algorithm' => 'Ed25519',
            'public_key_path' => $paths['public'], 'private_key_reference' => $paths['private'],
            'active_from' => $activeFrom, 'retire_at' => null, 'revoked_at' => null,
            'status' => $status,
        ];
    }
}
