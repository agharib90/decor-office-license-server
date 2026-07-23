<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('licenses', function (
            Blueprint $table,
        ): void {
            $table->string('deployment_mode', 40)
                ->default('local_hardware')
                ->after('license_model')
                ->index();
        });
    }

    public function down(): void
    {
        Schema::table('licenses', function (
            Blueprint $table,
        ): void {
            $table->dropIndex([
                'deployment_mode',
            ]);
            $table->dropColumn('deployment_mode');
        });
    }
};
