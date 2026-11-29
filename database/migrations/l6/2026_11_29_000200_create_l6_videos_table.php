<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Univers des videos L6 (reference l4_uploads + cache leger). Correlation
 * des couches : narration L3, pipeline L2, offre L1 (references logiques,
 * lecture seule, aucune duplication massive).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('l6_videos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('upload_id')->unique();   // l4_uploads.id
            $table->unsignedBigInteger('narration_job_id')->nullable()->index();
            $table->unsignedBigInteger('pipeline_run_id')->nullable()->index();
            $table->unsignedBigInteger('offer_id')->nullable()->index();
            $table->string('channel_code', 8)->index();         // fr | ar
            $table->string('language', 10)->nullable();
            $table->string('youtube_video_id', 64)->nullable()->index();
            $table->string('title')->nullable();
            $table->string('thumbnail_path', 500)->nullable();
            $table->timestamp('published_at')->nullable()->index();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->json('features')->nullable();   // caracteristiques L1-L3 (script, voix, variantes...)
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('l6_videos');
    }
};
