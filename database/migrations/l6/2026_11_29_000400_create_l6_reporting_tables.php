<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * YouTube Reporting API : jobs declares + rapports telecharges (CSV) +
 * metriques de portee (impressions/CTR des miniatures, report types
 * channel_reach_basic_a1 / channel_reach_combined_a1 documentes).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('l6_reporting_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('channel_code', 8)->index();
            $table->string('report_type_id', 64)->index();   // ex: channel_reach_basic_a1
            $table->string('external_job_id', 64)->unique(); // job_id de l'API
            $table->string('name', 190)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('l6_reporting_reports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('reporting_job_id')->index();
            $table->string('external_report_id', 64)->unique();  // id du rapport (backfill = NOUVEL id)
            $table->timestamp('start_time')->nullable();
            $table->timestamp('end_time')->nullable();
            $table->timestamp('api_create_time')->nullable();
            $table->timestamp('downloaded_at')->nullable();
            $table->string('file_path', 500)->nullable();
            $table->unsignedInteger('rows_imported')->default(0);
            $table->boolean('is_backfill')->default(false);
            $table->timestamps();
        });

        // Portee de miniatures par video/jour (rapports de portee CSV).
        Schema::create('l6_reach_metrics', function (Blueprint $table) {
            $table->id();
            $table->string('channel_code', 8)->index();
            $table->string('youtube_video_id', 64)->index();
            $table->date('captured_on')->index();
            $table->unsignedBigInteger('thumbnail_impressions')->nullable();
            $table->decimal('thumbnail_impressions_ctr', 6, 3)->nullable();
            $table->string('source_report_id', 64)->nullable();
            $table->unsignedBigInteger('replaces_report_id')->nullable();  // backfill : rapport remplace
            $table->timestamps();

            $table->unique(['channel_code', 'youtube_video_id', 'captured_on'], 'l6_reach_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('l6_reach_metrics');
        Schema::dropIfExists('l6_reporting_reports');
        Schema::dropIfExists('l6_reporting_jobs');
    }
};
