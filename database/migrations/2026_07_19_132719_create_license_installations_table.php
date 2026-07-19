<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'license_installations',
            function (Blueprint $table): void {
                $table->id();
                $table->foreignId('license_id')
                    ->constrained()
                    ->cascadeOnDelete();
                $table->uuid('installation_id')->unique();
                $table->string('status', 30)
                    ->default('active')
                    ->index();
                $table->string('machine_name')->nullable();
                $table->string('application_version', 80)
                    ->nullable();
                $table->timestamp('activated_at')->nullable();
                $table->timestamp('first_seen_at')->nullable();
                $table->timestamp('last_seen_at')
                    ->nullable()
                    ->index();
                $table->string('last_ip_address', 45)->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->index(['license_id', 'status']);
            },
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('license_installations');
    }
};