<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(
            'offline_activation_requests',
            function (Blueprint $table): void {
                $table->foreignId('license_id')
                    ->nullable()
                    ->constrained()
                    ->nullOnDelete();
                $table->foreignId('license_installation_id')
                    ->nullable()
                    ->constrained()
                    ->nullOnDelete();
                $table->foreignId('issued_by')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
                $table->timestamp('issued_at')
                    ->nullable()
                    ->index();
                $table->string('license_filename')
                    ->nullable();
                $table->char('license_file_sha256', 64)
                    ->nullable()
                    ->unique();
                $table->longText('issued_file_contents')
                    ->nullable();

                $table->index([
                    'status',
                    'issued_at',
                ]);
            },
        );
    }

    public function down(): void
    {
        Schema::table(
            'offline_activation_requests',
            function (Blueprint $table): void {
                $table->dropIndex([
                    'status',
                    'issued_at',
                ]);
                $table->dropForeign(['license_id']);
                $table->dropForeign([
                    'license_installation_id',
                ]);
                $table->dropForeign(['issued_by']);
                $table->dropColumn([
                    'license_id',
                    'license_installation_id',
                    'issued_by',
                    'issued_at',
                    'license_filename',
                    'license_file_sha256',
                    'issued_file_contents',
                ]);
            },
        );
    }
};
