<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'offline_activation_requests',
            function (Blueprint $table): void {
                $table->id();
                $table->uuid('request_id')->unique();
                $table->uuid('installation_id')->index();
                $table->foreignId('product_id')
                    ->constrained()
                    ->restrictOnDelete();
                $table->foreignId('imported_by')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
                $table->string('status', 30)
                    ->default('pending')
                    ->index();
                $table->string('deployment_mode', 40)->index();
                $table->string('machine_name')->nullable();
                $table->string('application_version', 80)
                    ->nullable();
                $table->char('device_fingerprint', 64);
                $table->text('device_public_key');
                $table->char('file_sha256', 64)->unique();
                $table->timestamp('generated_at');
                $table->timestamp('imported_at')->index();
                $table->json('payload');
                $table->timestamps();

                $table->index([
                    'product_id',
                    'status',
                    'imported_at',
                ]);
            },
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('offline_activation_requests');
    }
};
