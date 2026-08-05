<?php

namespace App\Console\Commands;

use App\Services\Licensing\LicenseOperationsService;
use Illuminate\Console\Command;

class RunLicenseOperations extends Command
{
    protected $signature = 'license:operations {operation=all} {--dry-run}';

    protected $description = 'Run monitored licensing control-plane operations';

    public function handle(LicenseOperationsService $operations): int
    {
        $selected = $this->argument('operation') === 'all' ? LicenseOperationsService::OPERATIONS : [$this->argument('operation')];
        foreach ($selected as $operation) {
            $result = $operations->run((string) $operation, (bool) $this->option('dry-run'));
            $this->info($result['operation'].': '.$result['affected'].' affected');
        }

        return self::SUCCESS;
    }
}
