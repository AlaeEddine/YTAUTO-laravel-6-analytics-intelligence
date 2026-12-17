<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tables additives L6 (Phase 5) : sources de trafic, geographie, lieux de lecture.
 * Donnees exclusivement issues de YouTube Analytics API reports.query (read-only).
 * Aucune table non l6_* n'est touchee.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('l6_traffic_source_metrics', function (Blueprint $table) {
            $table->id();
            $table->string('channel_code', 8)->index();
            $table->date('captured_on')->index();
            $table->string('traffic_source_type', 64)->index();
            $table->unsignedBigInteger('views')->nullable();
            $table->unsignedBigInteger('estimated_minutes_watched')->nullable();
            $table->json('raw')->nullable();
            $table->timestamps();

            $table->unique(['channel_code', 'captured_on', 'traffic_source_type'], 'l6_traffic_unique');
        });

        Schema::create('l6_playback_location_metrics', function (Blueprint $table) {
            $table->id();
            $table->string('channel_code', 8)->index();
            $table->date('captured_on')->index();
            $table->string('playback_location_type', 64)->index();
            $table->unsignedBigInteger('views')->nullable();
            $table->unsignedBigInteger('estimated_minutes_watched')->nullable();
            $table->json('raw')->nullable();
            $table->timestamps();

            $table->unique(['channel_code', 'captured_on', 'playback_location_type'], 'l6_playback_unique');
        });

        Schema::create('l6_geography_metrics', function (Blueprint $table) {
            $table->id();
            $table->string('channel_code', 8)->index();
            $table->date('window_start')->index();
            $table->date('window_end')->index();
            $table->string('country', 16)->index();
            $table->unsignedBigInteger('views')->nullable();
            $table->unsignedBigInteger('estimated_minutes_watched')->nullable();
            $table->unsignedInteger('average_view_duration_seconds')->nullable();
            $table->decimal('average_view_percentage', 6, 2)->nullable();
            $table->bigInteger('subscribers_gained')->nullable();
            $table->json('raw')->nullable();
            $table->timestamps();

            $table->unique(['channel_code', 'window_start', 'window_end', 'country'], 'l6_geo_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('l6_geography_metrics');
        Schema::dropIfExists('l6_playback_location_metrics');
        Schema::dropIfExists('l6_traffic_source_metrics');
    }
};
