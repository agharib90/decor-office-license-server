<?php

namespace App\Console\Commands;

use App\Services\Licensing\LicenseBackupService;
use Illuminate\Console\Command;

class ManageLicenseBackups extends Command
{
    protected $signature = 'license:backup {action=preflight} {artifact?} {--execute}';

    protected $description = 'Preflight, create, or verify encrypted license-server backups';

    public function handle(LicenseBackupService $backups): int
    {
        $action = (string) $this->argument('action');
        $result = match ($action) {
            'preflight' => $backups->preflight(),
            'verify' => $backups->verifyLatest(),
            'restore-preflight' => $backups->restorePreflight((string) $this->argument('artifact')),
            'create' => $this->option('execute') ? $backups->create() : ['dry_run' => true, 'preflight' => $backups->preflight()],
            default => throw new \InvalidArgumentException("Unknown backup action [{$action}]."),
        };
        $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
