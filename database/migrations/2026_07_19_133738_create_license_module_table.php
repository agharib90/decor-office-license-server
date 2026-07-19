<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'license_module',
            function (Blueprint $table): void {
                $table->foreignId('license_id')
                    ->constrained()
                    ->cascadeOnDelete();
                $table->foreignId('module_id')
                    ->constrained()
                    ->restrictOnDelete();
                $table->timestamps();

                $table->primary(['license_id', 'module_id']);
            },
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('license_module');
    }
};