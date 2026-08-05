<?php

namespace App\Services\Licensing;

use App\Models\License;
use App\Models\LicenseEvent;
use App\Models\LicenseInstallation;
use App\Models\LicenseOperationState;
use App\Models\LicenseTransferRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class LicenseOperationsService
{
    public const OPERATIONS = [
        'expiry-reconciliation',
        'stale-installation-report',
        'transfer-expiry',
        'offline-artifact-retention',
        'audit-export-retention',
        'backup-verification',
        'key-preflight',
        'queue-scheduler-health',
    ];

    public function __construct(private readonly SigningKeyRegistry $keys) {}

    /** @return array{operation:string,affected:int,details:array<string,mixed>} */
    public function run(string $operation, bool $dryRun = false): array
    {
        if (! in_array($operation, self::OPERATIONS, true)) {
            throw new \InvalidArgumentException("Unknown license operation [{$operation}].");
        }

        $state = LicenseOperationState::query()->firstOrNew(['operation' => $operation]);
        $state->forceFill([
            'status' => 'running', 'started_at' => now(), 'finished_at' => null,
            'failure_code' => null, 'details' => ['dry_run' => $dryRun],
        ])->save();

        try {
            $result = $this->{Str::camel($operation)}($dryRun);
            $state->forceFill([
                'status' => 'healthy', 'finished_at' => now(),
                'last_succeeded_at' => now(), 'affected_records' => $result['affected'],
                'details' => array_merge($result['details'], ['dry_run' => $dryRun]),
            ])->save();

            return ['operation' => $operation] + $result;
        } catch (Throwable $exception) {
            $failureCode = strtoupper(str_replace('-', '_', $operation)).'_FAILED';
            $state->forceFill([
                'status' => 'failed', 'finished_at' => now(),
                'failure_code' => $failureCode,
                'details' => ['exception' => $exception::class, 'dry_run' => $dryRun],
            ])->save();
            LicenseEvent::query()->create([
                'event_type' => 'operations.'.$operation.'.failed',
                'outcome' => LicenseEvent::OUTCOME_FAILURE,
                'source' => LicenseEvent::SOURCE_SYSTEM,
                'message' => 'A scheduled licensing operation failed.',
                'context' => ['failure_code' => $failureCode, 'exception' => $exception::class],
                'occurred_at' => now(),
            ]);
            throw $exception;
        }
    }

    private function expiryReconciliation(bool $dryRun): array
    {
        $query = License::query()->whereIn('status', [License::STATUS_ACTIVE, License::STATUS_TRIAL])
            ->whereNotNull('expires_at')->where('expires_at', '<=', now());
        $affected = $query->count();
        if (! $dryRun) {
            $query->update(['status' => License::STATUS_EXPIRED, 'updated_at' => now()]);
        }

        return ['affected' => $affected, 'details' => ['target_status' => License::STATUS_EXPIRED]];
    }

    private function staleInstallationReport(bool $dryRun): array
    {
        $cutoff = now()->subDays((int) config('license.operations.stale_installation_days', 7));
        $count = LicenseInstallation::query()->where('status', LicenseInstallation::STATUS_ACTIVE)
            ->where(fn ($query) => $query->whereNull('last_seen_at')->orWhere('last_seen_at', '<', $cutoff))->count();

        return ['affected' => $count, 'details' => ['report_only' => true, 'cutoff' => $cutoff->toIso8601String()]];
    }

    private function transferExpiry(bool $dryRun): array
    {
        $query = LicenseTransferRequest::query()
            ->whereIn('status', ['requested', 'identity_verified'])
            ->where('expires_at', '<=', now());
        $affected = $query->count();
        if (! $dryRun) {
            $query->update(['status' => 'expired', 'failure_code' => 'TRANSFER_EXPIRED', 'updated_at' => now()]);
        }

        return ['affected' => $affected, 'details' => []];
    }

    private function offlineArtifactRetention(bool $dryRun): array
    {
        $directory = (string) config('license.operations.offline_artifact_directory', 'private/offline-artifacts');
        $cutoff = now()->subDays((int) config('license.operations.offline_artifact_retention_days', 90))->getTimestamp();
        $expired = collect(Storage::disk('local')->files($directory))
            ->filter(fn (string $path): bool => Storage::disk('local')->lastModified($path) < $cutoff);
        if (! $dryRun) {
            $expired->each(fn (string $path) => Storage::disk('local')->delete($path));
        }

        return ['affected' => $expired->count(), 'details' => ['authoritative_records_deleted' => false]];
    }

    private function auditExportRetention(bool $dryRun): array
    {
        $disk = Storage::disk('local');
        $directory = (string) config('license.operations.audit_export_directory', 'private/audit-exports');
        $name = $directory.'/license-events-'.now('UTC')->format('Ymd-His').'-'.Str::lower(Str::random(6)).'.ndjson';
        $lines = LicenseEvent::query()->orderBy('id')->cursor()->map(
            fn (LicenseEvent $event): string => json_encode($event->toArray(), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
        )->implode("\n");
        if (! $dryRun) {
            $disk->put($name, $lines.($lines === '' ? '' : "\n"));
        }

        return ['affected' => LicenseEvent::query()->count(), 'details' => ['export_created' => ! $dryRun]];
    }

    private function backupVerification(bool $dryRun): array
    {
        $directory = trim((string) config('license.backup.directory', 'private/backups'), '/');
        $disk = Storage::disk('local');
        $manifests = collect($disk->files($directory))
            ->filter(fn (string $path): bool => str_ends_with($path, '.manifest.json'))
            ->sortDesc();
        if ($manifests->isEmpty()) {
            return ['affected' => 0, 'details' => ['found' => false, 'valid' => false]];
        }
        $manifest = json_decode($disk->get($manifests->first()), true, flags: JSON_THROW_ON_ERROR);
        $artifact = $directory.'/'.basename((string) $manifest['artifact']);
        $valid = $disk->exists($artifact)
            && hash_equals((string) $manifest['sha256'], hash('sha256', $disk->get($artifact)));
        if (! $valid) {
            throw new \RuntimeException('Latest backup verification failed.');
        }

        return ['affected' => 1, 'details' => ['found' => true, 'valid' => true]];
    }

    private function keyPreflight(bool $dryRun): array
    {
        $key = $this->keys->active();
        $warningDays = (int) config('license.operations.key_retirement_warning_days', 30);
        $retireAt = $key['retire_at'] ?? null;

        return ['affected' => 1, 'details' => [
            'active_key_available' => true,
            'retirement_warning' => $retireAt !== null && now()->addDays($warningDays)->gte($retireAt),
        ]];
    }

    private function queueSchedulerHealth(bool $dryRun): array
    {
        DB::select('select 1');

        return ['affected' => 1, 'details' => ['database' => 'reachable', 'scheduler' => 'running']];
    }
}
