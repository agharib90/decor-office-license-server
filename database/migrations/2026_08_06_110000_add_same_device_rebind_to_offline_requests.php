<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offline_activation_requests', function (Blueprint $table): void {
            $table->string('rebind_status', 32)->nullable()->index();
            $table->foreignId('rebind_license_id')->nullable()
                ->constrained('licenses')->restrictOnDelete();
            $table->foreignId('rebind_old_installation_id')->nullable()
                ->constrained('license_installations')->restrictOnDelete();
            $table->json('hardware_match_json')->nullable();
            $table->string('rebind_reason', 500)->nullable();
            $table->foreignId('rebind_reviewed_by')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->timestamp('rebind_reviewed_at')->nullable();
            $table->uuid('rebind_idempotency_key')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('offline_activation_requests', function (Blueprint $table): void {
            $table->dropForeign(['rebind_license_id']);
            $table->dropForeign(['rebind_old_installation_id']);
            $table->dropForeign(['rebind_reviewed_by']);
            $table->dropUnique(['rebind_idempotency_key']);
            $table->dropIndex(['rebind_status']);
            $table->dropColumn([
                'rebind_status',
                'rebind_license_id',
                'rebind_old_installation_id',
                'hardware_match_json',
                'rebind_reason',
                'rebind_reviewed_by',
                'rebind_reviewed_at',
                'rebind_idempotency_key',
            ]);
        });
    }
};
