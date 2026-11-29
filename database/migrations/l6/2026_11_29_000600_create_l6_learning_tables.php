<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Learning engine : observations, recommandations VERSIONNEES (evidence,
 * approbation, evaluation), experiments, etats et quotas.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Observations issues de l'analyse deterministe (patterns, anomalies).
        Schema::create('l6_learning_observations', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 40)->index();    // pattern | anomaly | correlation
            $table->string('channel_code', 8)->nullable()->index();
            $table->string('language', 10)->nullable()->index();
            $table->string('topic', 64)->index();   // hook_duration | thumbnail_contrast | ...
            $table->text('description');
            $table->json('data')->nullable();       // chiffres reels, segmentations, echantillons
            $table->unsignedInteger('sample_size')->default(0);
            $table->decimal('confidence', 5, 2)->default(0);
            $table->string('status', 20)->default('new');  // new | used | rejected
            $table->timestamp('observed_at')->nullable();
            $table->timestamps();
        });

        // Recommandations versionnees (strategie structurable pour L2/L3).
        Schema::create('l6_recommendations', function (Blueprint $table) {
            $table->id();
            $table->string('strategy_key', 64)->index();   // faster_job_intro, hook_max_duration...
            $table->string('language', 10)->nullable()->index();  // fr | ar (segmentation obligatoire)
            $table->string('scope', 120)->nullable();
            $table->text('problem');
            $table->text('observation');
            $table->json('evidence')->nullable();          // donnees sources, periodes, comparaisons
            $table->json('hypothesis')->nullable();
            $table->json('action')->nullable();             // ex: {"hook_max_duration":7}
            $table->unsignedInteger('sample_size')->default(0);
            $table->decimal('confidence', 5, 2)->default(0);
            $table->string('status', 20)->default('draft')->index();
            // draft | proposed | approved | applied | rejected | retired | evaluated
            $table->unsignedInteger('version')->default(1);
            $table->json('evaluation')->nullable();         // resultats de validation (confirmee/negative/inconclusive)
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();
        });

        // Evaluations de recommandations (avant/apres vs baseline).
        Schema::create('l6_recommendation_evaluations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('recommendation_id')->index();
            $table->json('baseline')->nullable();      // cohortes de reference
            $table->json('variant')->nullable();      // productions posterieures
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->string('result', 20)->default('pending'); // confirmed | negative | inconclusive | pending
            $table->json('metrics')->nullable();
            $table->timestamp('measured_at')->nullable();
            $table->timestamps();
        });

        // Experiences (baseline vs variante, seuils minimaux).
        Schema::create('l6_experiments', function (Blueprint $table) {
            $table->id();
            $table->string('name', 190);
            $table->string('language', 10)->nullable();
            $table->text('hypothesis');
            $table->string('baseline_desc')->nullable();
            $table->string('variant_desc')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->unsignedInteger('min_sample')->default(8);
            $table->string('primary_metric', 64)->nullable();   // ex: retention_30s
            $table->json('results')->nullable();
            $table->string('conclusion', 20)->default('running'); // running | confirmed | negative | inconclusive
            $table->timestamps();
        });

        // Compteur de quota par projet Analytics (independants).
        Schema::create('l6_quota_usage', function (Blueprint $table) {
            $table->id();
            $table->string('channel_code', 8)->index();
            $table->string('api', 32)->index();           // analytics | reporting
            $table->date('usage_date')->index();
            $table->unsignedInteger('units_used')->default(0);
            $table->timestamps();

            $table->unique(['channel_code', 'api', 'usage_date'], 'l6_quota_unique');
        });

        // Etat (curseurs) + journal des evenements API.
        Schema::create('l6_state', function (Blueprint $table) {
            $table->id();
            $table->string('key', 190)->unique();
            $table->text('value')->nullable();
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('l6_api_events', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 64)->index();   // analytics.fr | reporting.ar | oauth.fr ...
            $table->string('event', 64);
            $table->unsignedInteger('http_status')->nullable();
            $table->text('context')->nullable();   // expurge des secrets
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('l6_api_events');
        Schema::dropIfExists('l6_state');
        Schema::dropIfExists('l6_quota_usage');
        Schema::dropIfExists('l6_experiments');
        Schema::dropIfExists('l6_recommendation_evaluations');
        Schema::dropIfExists('l6_recommendations');
        Schema::dropIfExists('l6_learning_observations');
    }
};
