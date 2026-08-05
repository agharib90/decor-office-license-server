<?php

namespace App\Console\Commands;

use App\Services\Licensing\SigningKeyRegistry;
use Illuminate\Console\Command;

class ManageLicenseKeys extends Command
{
    protected $signature = 'license:keys
        {action=list : list, preflight, activate, or retire}
        {key_id? : Prepared key identifier}
        {--apply : Persist the requested state change}';

    protected $description = 'Inspect and safely stage versioned licensing signing keys';

    public function handle(SigningKeyRegistry $registry): int
    {
        $action = strtolower((string) $this->argument('action'));
        if (! in_array($action, ['list', 'preflight', 'activate', 'retire'], true)) {
            $this->error('Unknown key action.');

            return self::INVALID;
        }
        $keys = $registry->all();
        if (in_array($action, ['list', 'preflight'], true)) {
            $this->table(['Key ID', 'Purpose', 'Status', 'Active from', 'Retire at', 'Private available'], array_map(
                fn (array $key): array => [
                    $registry->keyId($key), $key['purpose'], $key['status'],
                    $key['active_from'] ?? '-', $key['retire_at'] ?? '-',
                    is_file((string) ($key['private_key_reference'] ?? '')) ? 'yes' : 'no',
                ],
                $keys,
            ));

            return self::SUCCESS;
        }
        $keyId = (string) $this->argument('key_id');
        if ($keyId === '') {
            $this->error('key_id is required.');

            return self::INVALID;
        }
        $changes = $action === 'activate'
            ? ['status' => 'active', 'active_from' => now()->utc()->toIso8601String(), 'revoked_at' => null]
            : ['status' => 'retired', 'retire_at' => now()->utc()->toIso8601String()];

        if (! $this->option('apply')) {
            $this->warn("Dry run: {$action} {$keyId}. Re-run with --apply after overlap preflight.");

            return self::SUCCESS;
        }
        $registry->persistState($keyId, $changes);
        $this->info("Key state updated: {$keyId}.");

        return self::SUCCESS;
    }
}
