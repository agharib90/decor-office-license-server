<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('licenses', function (Blueprint $table): void {
            $table->unsignedSmallInteger('max_installations')
                ->default(1)
                ->after('max_users');
        });

        Schema::table(
            'license_installations',
            function (Blueprint $table): void {
                $table->unsignedInteger('lease_epoch')
                    ->default(1)
                    ->after('status');
                $table->unsignedBigInteger('last_lease_sequence')
                    ->default(0)
                    ->after('lease_epoch');
                $table->char('device_fingerprint', 64)
                    ->nullable()
                    ->after('application_version')
                    ->index();
                $table->string('device_public_key', 64)
                    ->nullable()
                    ->after('device_fingerprint');
                $table->string('device_key_id', 100)
                    ->nullable()
                    ->after('device_public_key');
            },
        );

        Schema::create(
            'license_device_credentials',
            function (Blueprint $table): void {
                $table->id();
                $table->foreignId('license_installation_id')
                    ->constrained('license_installations')
                    ->restrictOnDelete();
                $table->uuid('credential_id')->unique();
                $table->char('credential_hash', 64);
                $table->text('credential_ciphertext');
                $table->string('credential_status', 30)
                    ->default('active')
                    ->index();
                $table->timestamp('issued_at');
                $table->timestamp('expires_at')->nullable()->index();
                $table->timestamp('rotated_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->timestamp('last_authenticated_at')->nullable();
                $table->char('device_fingerprint', 64)->index();
                $table->string('device_public_key', 64);
                $table->string('device_key_id', 100)->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->index([
                    'license_installation_id',
                    'credential_status',
                ], 'device_credentials_installation_status_index');
            },
        );

        Schema::create(
            'license_idempotency_requests',
            function (Blueprint $table): void {
                $table->id();
                $table->uuid('request_id')->unique();
                $table->string('operation', 40)->index();
                $table->foreignId('license_id')
                    ->nullable()
                    ->constrained('licenses')
                    ->restrictOnDelete();
                $table->foreignId('license_installation_id')
                    ->nullable()
                    ->constrained('license_installations')
                    ->restrictOnDelete();
                $table->char('request_hash', 64);
                $table->unsignedSmallInteger('response_status')->nullable();
                $table->json('response_envelope')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();

                $table->index([
                    'operation',
                    'license_installation_id',
                    'created_at',
                ], 'license_idempotency_scope_index');
            },
        );

        Schema::create(
            'license_leases',
            function (Blueprint $table): void {
                $table->id();
                $table->uuid('lease_id')->unique();
                $table->foreignId('license_id')
                    ->constrained('licenses')
                    ->restrictOnDelete();
                $table->foreignId('license_installation_id')
                    ->constrained('license_installations')
                    ->restrictOnDelete();
                $table->unsignedBigInteger('sequence');
                $table->unsignedInteger('epoch');
                $table->string('status', 30)->index();
                $table->uuid('request_id')->unique();
                $table->char('request_hash', 64);
                $table->timestamp('issued_at');
                $table->timestamp('valid_from');
                $table->timestamp('valid_until')->index();
                $table->timestamp('next_check_at')->nullable()->index();
                $table->timestamp('revoked_at')->nullable();
                $table->boolean('is_current')->default(true)->index();
                $table->json('response_envelope');
                $table->timestamps();

                $table->unique(
                    ['license_installation_id', 'epoch', 'sequence'],
                    'license_leases_installation_epoch_sequence_unique',
                );
                $table->index(
                    ['license_id', 'license_installation_id', 'is_current'],
                    'license_leases_current_lookup_index',
                );
            },
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('license_leases');
        Schema::dropIfExists('license_idempotency_requests');
        Schema::dropIfExists('license_device_credentials');

        Schema::table(
            'license_installations',
            function (Blueprint $table): void {
                $table->dropColumn([
                    'lease_epoch',
                    'last_lease_sequence',
                    'device_fingerprint',
                    'device_public_key',
                    'device_key_id',
                ]);
            },
        );

        Schema::table('licenses', function (Blueprint $table): void {
            $table->dropColumn('max_installations');
        });
    }
};
