<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Analyses (calculees, clairement distinctes des mesures API) :
 *  - l6_thumbnail_analyses : miniatures (GD + OCR optionnel + simulation
 *    downscale ; SCORES DE SIMULATION, jamais presentes comme mesures YouTube) ;
 *  - l6_video_analyses     : qualite technique (ffprobe optionnel) + editoriale
 *    (caracteristiques des scripts L2) ;
 *  - l6_video_scores       : scores versionnes, recalculables, facteurs exposes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('l6_thumbnail_analyses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('video_id')->index();
            $table->string('thumbnail_path', 500)->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->decimal('aspect_ratio', 8, 4)->nullable();
            $table->json('metrics')->nullable();      // contraste, densite, regions de texte...
            $table->json('downscale_scores')->nullable(); // 320x180 / 160x90 (SIMULATION)
            $table->json('ocr_text')->nullable();      // si tesseract present (optionnel)
            $table->json('score')->nullable();        // facteurs + pondérations + version
            $table->string('analyzer_version', 16)->default('1.0');
            $table->timestamp('analyzed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('l6_video_analyses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('video_id')->index();
            $table->json('technical')->nullable();    // ffprobe optionnel : resolution, codec, bitrate, audio...
            $table->json('editorial')->nullable();     // script L2 : longueur, hook estime, CTA, sections...
            $table->json('score')->nullable();
            $table->string('analyzer_version', 16)->default('1.0');
            $table->timestamp('analyzed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('l6_video_scores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('video_id')->index();
            $table->string('score_key', 64)->index();   // thumbnail_quality, mobile_readability, retention...
            $table->decimal('value', 8, 2);
            $table->json('factors')->nullable();       // facteurs reels utilises
            $table->json('weights')->nullable();        // pondérations exposees
            $table->string('version', 16)->default('1.0');
            $table->string('basis')->default('calculated'); // measured | calculated | simulation
            $table->timestamp('calculated_at')->nullable();
            $table->timestamps();

            $table->unique(['video_id', 'score_key', 'version'], 'l6_score_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('l6_video_scores');
        Schema::dropIfExists('l6_video_analyses');
        Schema::dropIfExists('l6_thumbnail_analyses');
    }
};
