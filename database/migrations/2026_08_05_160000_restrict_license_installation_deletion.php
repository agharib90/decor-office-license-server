<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('license_installations', function (Blueprint $table): void {
            $table->dropForeign(['license_id']);
            $table->foreign('license_id')
                ->references('id')
                ->on('licenses')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('license_installations', function (Blueprint $table): void {
            $table->dropForeign(['license_id']);
            $table->foreign('license_id')
                ->references('id')
                ->on('licenses')
                ->cascadeOnDelete();
        });
    }
};
