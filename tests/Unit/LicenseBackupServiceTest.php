<?php

namespace Tests\Unit;

use App\Services\Licensing\LicenseBackupService;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class LicenseBackupServiceTest extends TestCase
{
    private string $keyPath;

    protected function setUp(): void
    {
        parent::setUp();
        $directory = storage_path('framework/testing/backup-'.Str::uuid());
        mkdir($directory, 0700, true);
        $this->keyPath = $directory.'/backup.key';
        file_put_contents($this->keyPath, base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)));
        config(['license.backup.encryption_key_reference' => $this->keyPath]);
    }

    protected function tearDown(): void
    {
        @unlink($this->keyPath);
        @rmdir(dirname($this->keyPath));
        parent::tearDown();
    }

    public function test_backup_envelope_is_compressed_encrypted_and_restorable_in_memory(): void
    {
        $service = app(LicenseBackupService::class);
        $sql = "-- MySQL dump\nCREATE TABLE licenses (id bigint);\n";
        $sealed = $service->seal($sql);

        $this->assertStringStartsWith("DOLS-BACKUP-1\0", $sealed);
        $this->assertStringNotContainsString('CREATE TABLE', $sealed);
        $this->assertSame($sql, $service->open($sealed));
    }

    public function test_tampered_backup_is_rejected(): void
    {
        $service = app(LicenseBackupService::class);
        $sealed = $service->seal('-- MySQL dump');
        $sealed[strlen($sealed) - 1] = chr(ord($sealed[strlen($sealed) - 1]) ^ 1);

        $this->expectException(RuntimeException::class);
        $service->open($sealed);
    }
}
