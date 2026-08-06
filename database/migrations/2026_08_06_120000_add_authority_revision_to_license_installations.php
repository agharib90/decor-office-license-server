<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('license_installations', function (Blueprint $table): void {
            $table->unsignedInteger('authority_revision')
                ->default(0)
                ->after('last_lease_sequence');
        });

        $hasOfflineIssuances = Schema::hasTable('offline_license_issuances');

        DB::table('license_installations')
            ->select('id')
            ->orderBy('id')
            ->chunkById(100, function ($installations) use ($hasOfflineIssuances): void {
                foreach ($installations as $installation) {
                    $onlineDocuments = DB::table('license_leases')
                        ->where('license_installation_id', $installation->id)
                        ->count();

                    $offlineDocuments = $hasOfflineIssuances
                        ? DB::table('offline_license_issuances')
                            ->where('license_installation_id', $installation->id)
                            ->count()
                        : 0;

                    DB::table('license_installations')
                        ->where('id', $installation->id)
                        ->update([
                            'authority_revision' => $onlineDocuments + $offlineDocuments,
                        ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('license_installations', function (Blueprint $table): void {
            $table->dropColumn('authority_revision');
        });
    }
};