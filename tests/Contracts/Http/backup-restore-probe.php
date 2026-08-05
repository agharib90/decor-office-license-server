<?php

declare(strict_types=1);

use App\Services\Licensing\LicenseBackupService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

foreach ([
    'DB_CONNECTION' => 'mysql',
    'DB_HOST' => getenv('CONTRACT_DB_HOST'),
    'DB_PORT' => getenv('CONTRACT_DB_PORT'),
    'DB_DATABASE' => getenv('CONTRACT_DB_DATABASE'),
    'DB_USERNAME' => getenv('CONTRACT_DB_USERNAME'),
    'DB_PASSWORD' => getenv('CONTRACT_DB_PASSWORD'),
] as $name => $value) {
    putenv($name.'='.$value);
    $_ENV[$name] = $value;
    $_SERVER[$name] = $value;
}

require dirname(__DIR__, 3).'/vendor/autoload.php';
$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$testing = storage_path('framework/testing/e2e-recovery-'.Str::uuid());
mkdir($testing, 0700, true);
$backupKey = $testing.'/backup.key';
$signingPrivate = $testing.'/signing-private.key';
$signingPublic = $testing.'/signing-public.key';
file_put_contents($backupKey, base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)));
$pair = sodium_crypto_sign_seed_keypair(hash('sha256', 'decor-office-real-http-contract-signing-key', true));
file_put_contents($signingPrivate, base64_encode(sodium_crypto_sign_secretkey($pair)));
file_put_contents($signingPublic, base64_encode(sodium_crypto_sign_publickey($pair)));
config([
    'license.backup.directory' => 'private/e2e-backups',
    'license.backup.encryption_key_reference' => $backupKey,
    'license.signing.private_key_path' => $signingPrivate,
    'license.signing.public_key_path' => $signingPublic,
]);

$exitCode = 0;
try {
    /** @var LicenseBackupService $backups */
    $backups = $app->make(LicenseBackupService::class);
    $manifest = $backups->create();
    $manifestFiles = collect(Storage::disk('local')->files('private/e2e-backups'))
        ->filter(fn (string $path): bool => str_ends_with($path, '.manifest.json'));
    if ($manifestFiles->count() !== 1) {
        throw new RuntimeException('Exactly one backup manifest was expected.');
    }
    $preflight = $backups->restorePreflight($manifestFiles->first());
    if (($preflight['valid'] ?? false) !== true || ($preflight['restore_executed'] ?? true) !== false) {
        throw new RuntimeException('Restore preflight did not preserve its non-executing boundary.');
    }
    $artifact = 'private/e2e-backups/'.basename((string) $manifest['artifact']);
    $sql = $backups->open(Storage::disk('local')->get($artifact));

    $defaults = $testing.'/restore.cnf';
    file_put_contents($defaults, "[client]\nuser=".getenv('RESTORE_DB_USERNAME')."\npassword=".getenv('RESTORE_DB_PASSWORD')."\nhost=".getenv('RESTORE_DB_HOST')."\nport=".getenv('RESTORE_DB_PORT')."\n");
    chmod($defaults, 0600);
    $restore = new Process([
        'mysql', '--defaults-extra-file='.$defaults, (string) getenv('RESTORE_DB_DATABASE'),
    ]);
    $restore->setInput($sql);
    $restore->setTimeout(180);
    $restore->mustRun();

    $source = new PDO(
        sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', getenv('DB_HOST'), getenv('DB_PORT'), getenv('DB_DATABASE')),
        (string) getenv('DB_USERNAME'),
        (string) getenv('DB_PASSWORD'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
    $target = new PDO(
        sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', getenv('RESTORE_DB_HOST'), getenv('RESTORE_DB_PORT'), getenv('RESTORE_DB_DATABASE')),
        (string) getenv('RESTORE_DB_USERNAME'),
        (string) getenv('RESTORE_DB_PASSWORD'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
    foreach (['licenses', 'license_installations', 'license_events', 'license_transfer_requests'] as $table) {
        $sourceCount = (int) $source->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
        $targetCount = (int) $target->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
        if ($sourceCount !== $targetCount) {
            throw new RuntimeException("Restored {$table} authority count differs from source.");
        }
    }
    $brokenAudit = (int) $target->query(
        'SELECT COUNT(*) FROM license_events WHERE event_uuid IS NULL OR event_hash IS NULL',
    )->fetchColumn();
    if ($brokenAudit !== 0) {
        throw new RuntimeException('Restored audit continuity contains an unhashed event.');
    }
    $completedTransfers = (int) $target->query(
        "SELECT COUNT(*) FROM license_transfer_requests WHERE status = 'completed'",
    )->fetchColumn();
    if ($completedTransfers < 1) {
        throw new RuntimeException('Restored authority is missing the completed E2E transfer.');
    }

    fwrite(STDOUT, "Encrypted backup restored into isolated MySQL with authority and audit continuity verified.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, 'Isolated backup/restore probe failed: '.$exception->getMessage()."\n");
    $exitCode = 1;
} finally {
    foreach ([$backupKey, $signingPrivate, $signingPublic, $testing.'/restore.cnf'] as $path) {
        @unlink($path);
    }
    @rmdir($testing);
}

exit($exitCode);
