<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('license_events', function (Blueprint $table): void {
            $table->foreignId('customer_id')
                ->nullable()
                ->after('id')
                ->constrained()
                ->nullOnDelete();

            $table->index([
                'customer_id',
                'occurred_at',
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('license_events', function (Blueprint $table): void {
            $table->dropIndex([
                'customer_id',
                'occurred_at',
            ]);

            $table->dropConstrainedForeignId('customer_id');
        });
    }
};
