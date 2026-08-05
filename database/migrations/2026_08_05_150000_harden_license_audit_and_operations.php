<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('license_events', function (Blueprint $table): void {
            $table->uuid('event_uuid')->nullable()->unique()->after('id');
            $table->uuid('correlation_id')->nullable()->index()->after('request_id');
            $table->string('user_agent', 500)->nullable()->after('ip_address');
            $table->uuid('license_uuid')->nullable()->index()->after('license_id');
            $table->uuid('installation_uuid')->nullable()->index()->after('license_installation_id');
            $table->json('before_state')->nullable()->after('context');
            $table->json('after_state')->nullable()->after('before_state');
            $table->char('previous_hash', 64)->nullable()->after('after_state');
            $table->char('event_hash', 64)->nullable()->unique()->after('previous_hash');
        });

        Schema::create('license_operation_states', function (Blueprint $table): void {
            $table->id();
            $table->string('operation', 80)->unique();
            $table->string('status', 30)->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable()->index();
            $table->timestamp('last_succeeded_at')->nullable()->index();
            $table->unsignedInteger('affected_records')->default(0);
            $table->string('failure_code', 100)->nullable();
            $table->json('details')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('license_operation_states');
        Schema::table('license_events', function (Blueprint $table): void {
            $table->dropColumn([
                'event_uuid', 'correlation_id', 'user_agent', 'license_uuid',
                'installation_uuid', 'before_state', 'after_state',
                'previous_hash', 'event_hash',
            ]);
        });
    }
};
