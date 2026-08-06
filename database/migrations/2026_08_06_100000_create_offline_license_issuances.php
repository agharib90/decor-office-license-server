<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offline_license_issuances', function (Blueprint $table): void {
            $table->id();
            $table->uuid('issuance_uuid')->unique();
            $table->foreignId('license_id')->constrained()->restrictOnDelete();
            $table->foreignId('license_installation_id')
                ->constrained('license_installations')->restrictOnDelete();
            $table->foreignId('offline_activation_request_id')->nullable()
                ->constrained('offline_activation_requests')->restrictOnDelete();
            $table->unsignedInteger('revision');
            $table->boolean('is_current')->default(true);
            $table->unsignedBigInteger('current_installation_id')
                ->nullable()
                ->storedAs('if(`is_current`, `license_installation_id`, null)');
            $table->string('status', 32)->default('current');
            $table->string('filename');
            $table->string('artifact_path');
            $table->longText('artifact_contents');
            $table->char('artifact_sha256', 64);
            $table->char('payload_sha256', 64);
            $table->char('snapshot_sha256', 64);
            $table->json('license_snapshot_json');
            $table->json('hardware_identity_snapshot_json')->nullable();
            $table->string('signing_key_id');
            $table->foreignId('issued_by')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at');
            $table->string('issue_reason', 500);
            $table->foreignId('supersedes_id')->nullable()
                ->constrained('offline_license_issuances')->restrictOnDelete();
            $table->uuid('idempotency_key')->nullable()->unique();
            $table->timestamps();

            $table->unique(
                ['license_installation_id', 'revision'],
                'offline_issuance_installation_revision_unique',
            );
            $table->unique(
                'current_installation_id',
                'offline_issuance_one_current_unique',
            );
            $table->index(['license_id', 'issued_at']);
            $table->index(['artifact_sha256', 'status']);
        });

        $legacy = DB::table('offline_activation_requests')
            ->whereNotNull('license_id')
            ->whereNotNull('license_installation_id')
            ->whereNotNull('issued_file_contents')
            ->orderBy('license_installation_id')
            ->orderBy('issued_at')
            ->orderBy('id')
            ->get()
            ->groupBy('license_installation_id');

        foreach ($legacy as $installationId => $requests) {
            $previousId = null;
            $total = $requests->count();

            foreach ($requests->values() as $index => $request) {
                $contents = (string) $request->issued_file_contents;
                $artifactHash = hash('sha256', $contents);
                $revision = $index + 1;
                $isCurrent = $revision === $total;
                $snapshot = [
                    'schema_version' => 1,
                    'legacy_backfill' => true,
                    'license_id' => (int) $request->license_id,
                    'license_installation_id' => (int) $installationId,
                ];
                $canonicalSnapshot = json_encode(
                    $snapshot,
                    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
                );
                $issuedAt = $request->issued_at ?? $request->updated_at ?? now();

                $id = DB::table('offline_license_issuances')->insertGetId([
                    'issuance_uuid' => (string) Str::uuid(),
                    'license_id' => $request->license_id,
                    'license_installation_id' => $installationId,
                    'offline_activation_request_id' => $request->id,
                    'revision' => $revision,
                    'is_current' => $isCurrent,
                    'status' => $isCurrent ? 'current' : 'superseded',
                    'filename' => $request->license_filename ?: 'legacy-license.dolic',
                    'artifact_path' => 'legacy-db://offline_activation_requests/'.$request->id,
                    'artifact_contents' => $contents,
                    'artifact_sha256' => $artifactHash,
                    'payload_sha256' => $artifactHash,
                    'snapshot_sha256' => hash('sha256', $canonicalSnapshot),
                    'license_snapshot_json' => $canonicalSnapshot,
                    'hardware_identity_snapshot_json' => null,
                    'signing_key_id' => 'legacy-unknown',
                    'issued_by' => $request->issued_by,
                    'issued_at' => $issuedAt,
                    'issue_reason' => 'legacy_backfill',
                    'supersedes_id' => $previousId,
                    'idempotency_key' => null,
                    'created_at' => $issuedAt,
                    'updated_at' => $issuedAt,
                ]);

                $previousId = $id;
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('offline_license_issuances');
    }
};
