<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive: raw provenance metadata for device metrics, aligning with
 * traffic/playback/geography metric tables used by SnapshotSyncService.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('l6_device_metrics', function (Blueprint $table) {
            if (! Schema::hasColumn('l6_device_metrics', 'raw')) {
                $table->json('raw')->nullable()->after('estimated_minutes_watched');
            }
        });
    }

    public function down(): void
    {
        Schema::table('l6_device_metrics', function (Blueprint $table) {
            if (Schema::hasColumn('l6_device_metrics', 'raw')) {
                $table->dropColumn('raw');
            }
        });
    }
};
