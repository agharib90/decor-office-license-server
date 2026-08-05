<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('license_transfer_requests', function (Blueprint $table): void {
            $table->id();
            $table->uuid('transfer_id')->unique();
            $table->foreignId('license_id')->constrained()->restrictOnDelete();
            $table->foreignId('old_installation_id')->constrained('license_installations')->restrictOnDelete();
            $table->foreignId('new_installation_id')->constrained('license_installations')->restrictOnDelete();
            $table->foreignId('offline_activation_request_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 40)->index();
            $table->string('reason', 500)->nullable();
            $table->json('evidence');
            $table->timestamp('requested_at');
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamp('expires_at')->index();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('idempotency_key')->unique();
            $table->char('request_hash', 64);
            $table->char('claim_token_hash', 64);
            $table->text('claim_token_ciphertext');
            $table->uuid('audit_correlation_id')->index();
            $table->string('failure_code', 100)->nullable();
            $table->json('result_envelope')->nullable();
            $table->timestamps();
            $table->index(['license_id', 'status']);
            $table->unique(['old_installation_id', 'new_installation_id', 'status'], 'transfer_device_status_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('license_transfer_requests');
    }
};
