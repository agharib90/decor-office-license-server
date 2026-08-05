<?php

namespace App\Console\Commands;

use App\Models\License;
use App\Models\LicenseInstallation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class PreflightInstallationCapacity extends Command
{
    protected $signature = 'license:preflight-installation-capacity
        {--proposed-default=1 : Capacity used before the migration exists}';

    protected $description =
        'Read-only report of licenses exceeding installation capacity.';

    public function handle(): int
    {
        $proposedDefault = max(1, (int) $this->option('proposed-default'));
        $hasCapacityColumn = Schema::hasColumn(
            'licenses',
            'max_installations',
        );
        $licenses = License::query()
            ->withCount([
                'installations as active_installations_count' => fn ($query) => $query->where(
                    'status',
                    LicenseInstallation::STATUS_ACTIVE,
                ),
            ])
            ->orderBy('id')
            ->get();
        $violations = $licenses->filter(function (License $license) use (
            $hasCapacityColumn,
            $proposedDefault,
        ): bool {
            $capacity = $hasCapacityColumn
                ? max(1, (int) $license->max_installations)
                : $proposedDefault;

            return $license->active_installations_count > $capacity;
        });

        if ($violations->isEmpty()) {
            $this->info('No installation-capacity violations detected.');

            return self::SUCCESS;
        }

        $this->table(
            ['license_id', 'active_installations', 'capacity'],
            $violations->map(function (License $license) use (
                $hasCapacityColumn,
                $proposedDefault,
            ): array {
                return [
                    $license->license_id,
                    $license->active_installations_count,
                    $hasCapacityColumn
                        ? max(1, (int) $license->max_installations)
                        : $proposedDefault,
                ];
            })->all(),
        );
        $this->error(
            'Installation-capacity violations must be resolved before deployment.',
        );

        return self::FAILURE;
    }
}
