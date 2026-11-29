<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mesures collectees (Analytics API) : metriques ciblees par video/jour,
 * courbes de retention (100 points), metriques par type d'appareil.
 * Toutes les valeurs viennent des API ; AUCUNE valeur est estimee ici.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('l6_analytics_snapshots', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('video_id')->index();    // l6_videos.id
            $table->date('captured_on')->index();
            $table->unsignedBigInteger('views')->nullable();
            $table->unsignedBigInteger('engaged_views')->nullable();
            $table->unsignedBigInteger('estimated_minutes_watched')->nullable();
            $table->unsignedInteger('average_view_duration_seconds')->nullable();
            $table->decimal('average_view_percentage', 6, 2)->nullable();
            $table->unsignedBigInteger('likes')->nullable();
            $table->unsignedBigInteger('comments')->nullable();
            $table->unsignedBigInteger('shares')->nullable();
            $table->unsignedInteger('subscribers_gained')->nullable();
            $table->unsignedInteger('subscribers_lost')->nullable();
            $table->json('raw')->nullable();
            $table->timestamps();

            $table->unique(['video_id', 'captured_on']);
        });

        // Courbes de retention (dimension elapsedVideoTimeRatio : 100 points).
        Schema::create('l6_retention_points', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('video_id')->index();
            $table->date('captured_on')->index();
            $table->unsignedTinyInteger('elapsed_ratio_bucket');   // 1..100
            $table->decimal('audience_watch_ratio', 8, 5)->nullable();
            $table->decimal('relative_retention_performance', 8, 5)->nullable();
            $table->timestamps();

            $table->unique(['video_id', 'captured_on', 'elapsed_ratio_bucket'], 'l6_retention_unique');
        });

        // Metriques par type d'appareil (MOBILE / DESKTOP / TV / TABLET...).
        Schema::create('l6_device_metrics', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('video_id')->nullable()->index(); // null = chaine entiere
            $table->string('channel_code', 8)->index();
            $table->date('captured_on')->index();
            $table->string('device_type', 32)->index();
            $table->unsignedBigInteger('views')->nullable();
            $table->unsignedBigInteger('engaged_views')->nullable();
            $table->unsignedBigInteger('estimated_minutes_watched')->nullable();
            $table->timestamps();

            $table->unique(['video_id', 'channel_code', 'captured_on', 'device_type'], 'l6_device_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('l6_device_metrics');
        Schema::dropIfExists('l6_retention_points');
        Schema::dropIfExists('l6_analytics_snapshots');
    }
};
