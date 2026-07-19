<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('licenses', function (Blueprint $table): void {
            $table->id();
            $table->uuid('license_id')->unique();
            $table->foreignId('customer_id')
                ->constrained()
                ->restrictOnDelete();
            $table->foreignId('product_id')
                ->constrained()
                ->restrictOnDelete();
            $table->foreignId('plan_id')
                ->constrained()
                ->restrictOnDelete();
            $table->string('license_model', 30);
            $table->string('status', 30)->index();
            $table->unsignedInteger('max_users')->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('grace_ends_at')->nullable();
            $table->timestamp('maintenance_expires_at')->nullable();
            $table->string('version_entitlement', 80)->nullable();
            $table->timestamp('last_issued_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index([
                'customer_id',
                'product_id',
                'status',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('licenses');
    }
};