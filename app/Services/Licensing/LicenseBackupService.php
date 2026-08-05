<?php

namespace App\Services\Licensing;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

class LicenseBackupService
{
    public function __construct(private readonly SigningKeyRegistry $keys) {}

    /** @return array<string,mixed> */
    public function preflight(): array
    {
        $reference = (string) config('license.backup.encryption_key_reference');

        return [
            'database_driver' => DB::getDriverName(),
            'mysqldump_available' => $this->binaryAvailable('mysqldump'),
            'encryption_key_available' => $reference !== '' && is_readable($reference),
            'offsite_required' => (bool) config('license.backup.offsite_required', true),
            'rpo_hours' => (int) config('license.backup.rpo_hours', 24),
            'rto_hours' => (int) config('license.backup.rto_hours', 4),
        ];
    }

    /** @return array<string,mixed> */
    public function create(): array
    {
        $preflight = $this->preflight();
        if ($preflight['database_driver'] !== 'mysql' || ! $preflight['mysqldump_available'] || ! $preflight['encryption_key_available']) {
            throw new RuntimeException('Backup preflight failed; no backup was attempted.');
        }

        $connection = config('database.connections.mysql');
        $defaults = tempnam(sys_get_temp_dir(), 'license-mysql-');
        if ($defaults === false) {
            throw new RuntimeException('Unable to allocate a protected database defaults file.');
        }
        chmod($defaults, 0600);
        file_put_contents($defaults, "[client]\nuser=".$connection['username']."\npassword=".$connection['password']."\nhost=".$connection['host']."\nport=".$connection['port']."\n");

        try {
            $process = new Process([
                'mysqldump', '--defaults-extra-file='.$defaults, '--single-transaction',
                '--quick', '--skip-lock-tables', '--no-tablespaces', (string) $connection['database'],
            ]);
            $process->setTimeout(900);
            $process->mustRun();
            $sealed = $this->seal($process->getOutput());
        } finally {
            @unlink($defaults);
        }

        $directory = trim((string) config('license.backup.directory', 'private/backups'), '/');
        $base = 'license-server-'.now('UTC')->format('Ymd-His').'-'.Str::lower(Str::random(6));
        $artifact = $directory.'/'.$base.'.sql.gz.enc';
        Storage::disk('local')->put($artifact, $sealed);
        $manifest = $this->manifest($artifact, hash('sha256', $sealed));
        Storage::disk('local')->put($directory.'/'.$base.'.manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL);

        return $manifest;
    }

    /** @return array<string,mixed> */
    public function manifest(string $artifact, string $checksum): array
    {
        return [
            'format' => 1,
            'created_at' => now('UTC')->toIso8601String(),
            'artifact' => basename($artifact),
            'sha256' => $checksum,
            'encrypted' => true,
            'compression' => 'gzip',
            'application_version' => (string) config('app.version', env('APP_VERSION', 'unversioned')),
            'migrations' => collect(DB::table('migrations')->orderBy('batch')->orderBy('migration')->pluck('migration'))->values()->all(),
            'signing_keys' => collect($this->keys->all())->map(fn (array $key): array => [
                'key_id' => $this->keys->keyId($key),
                'status' => $key['status'] ?? 'unknown',
            ])->values()->all(),
            'private_key_material_included' => false,
            'rpo_hours' => (int) config('license.backup.rpo_hours', 24),
            'rto_hours' => (int) config('license.backup.rto_hours', 4),
            'offsite_copy_required' => (bool) config('license.backup.offsite_required', true),
        ];
    }

    /** @return array{found:bool,valid:bool,age_hours?:float} */
    public function verifyLatest(): array
    {
        $directory = trim((string) config('license.backup.directory', 'private/backups'), '/');
        $manifests = collect(Storage::disk('local')->files($directory))->filter(fn (string $path): bool => str_ends_with($path, '.manifest.json'))->sortDesc();
        if ($manifests->isEmpty()) {
            return ['found' => false, 'valid' => false];
        }
        $path = $manifests->first();
        $manifest = json_decode(Storage::disk('local')->get($path), true, flags: JSON_THROW_ON_ERROR);
        $artifact = $directory.'/'.basename((string) $manifest['artifact']);
        $valid = Storage::disk('local')->exists($artifact)
            && hash_equals((string) $manifest['sha256'], hash('sha256', Storage::disk('local')->get($artifact)));

        return ['found' => true, 'valid' => $valid, 'age_hours' => now()->diffInMinutes($manifest['created_at']) / 60];
    }

    public function restorePreflight(string $manifestPath): array
    {
        $manifest = json_decode(Storage::disk('local')->get($manifestPath), true, flags: JSON_THROW_ON_ERROR);
        $artifact = dirname($manifestPath).'/'.basename((string) $manifest['artifact']);
        $sealed = Storage::disk('local')->get($artifact);
        if (! hash_equals((string) $manifest['sha256'], hash('sha256', $sealed))) {
            throw new RuntimeException('Backup checksum verification failed.');
        }
        $plain = $this->open($sealed);

        return ['valid' => str_contains($plain, 'CREATE TABLE') || str_contains($plain, 'MySQL dump'), 'restore_executed' => false, 'target_must_be_isolated' => true];
    }

    public function seal(string $sql): string
    {
        $key = $this->backupKey();
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return 'DOLS-BACKUP-1'."\0".$nonce.sodium_crypto_secretbox(gzencode($sql, 9), $nonce, $key);
    }

    public function open(string $sealed): string
    {
        $prefix = 'DOLS-BACKUP-1'."\0";
        if (! str_starts_with($sealed, $prefix)) {
            throw new RuntimeException('Unsupported backup envelope.');
        }
        $body = substr($sealed, strlen($prefix));
        $nonce = substr($body, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $cipher = substr($body, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $compressed = sodium_crypto_secretbox_open($cipher, $nonce, $this->backupKey());
        $plain = $compressed === false ? false : gzdecode($compressed);
        if ($plain === false) {
            throw new RuntimeException('Backup decryption failed.');
        }

        return $plain;
    }

    private function backupKey(): string
    {
        $path = (string) config('license.backup.encryption_key_reference');
        $decoded = $path !== '' && is_readable($path) ? base64_decode(trim((string) file_get_contents($path)), true) : false;
        if ($decoded === false || strlen($decoded) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException('The externally referenced backup encryption key is unavailable or invalid.');
        }

        return $decoded;
    }

    private function binaryAvailable(string $binary): bool
    {
        $process = new Process([PHP_OS_FAMILY === 'Windows' ? 'where.exe' : 'which', $binary]);
        $process->run();

        return $process->isSuccessful();
    }
}
