<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'license_events',
            function (Blueprint $table): void {
                $table->id();
                $table->foreignId('license_id')
                    ->nullable()
                    ->constrained()
                    ->nullOnDelete();
                $table->foreignId('license_installation_id')
                    ->nullable()
                    ->constrained()
                    ->nullOnDelete();
                $table->foreignId('actor_id')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
                $table->string('event_type', 80)->index();
                $table->string('outcome', 30)->index();
                $table->string('source', 30)->index();
                $table->string('request_id', 100)
                    ->nullable()
                    ->index();
                $table->string('ip_address', 45)->nullable();
                $table->text('message')->nullable();
                $table->json('context')->nullable();
                $table->timestamp('occurred_at')->index();
                $table->timestamps();

                $table->index([
                    'license_id',
                    'occurred_at',
                ]);
            },
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('license_events');
    }
};