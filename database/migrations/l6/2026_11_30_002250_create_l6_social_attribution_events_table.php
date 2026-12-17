<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive L5->L6 attribution ingestion. Stores ONLY social/tracking metrics,
 * never YouTube Analytics metrics. Idempotent by dedupe_key.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('l6_social_attribution_events', function (Blueprint $table) {
            $table->id();
            $table->string('dedupe_key', 191)->unique();
            $table->string('source_system', 32)->index(); // l5
            $table->string('contract_version', 64)->index();
            $table->string('event_type', 64)->index();
            $table->string('platform', 32)->nullable()->index();
            $table->string('campaign_id', 64)->nullable()->index();
            $table->string('content_id', 64)->nullable()->index();
            $table->date('metric_date')->nullable()->index();
            $table->string('metric_type', 64)->index();
            $table->decimal('metric_value', 20, 4)->default(0);
            $table->timestamp('collected_at')->nullable();
            $table->json('payload');
            $table->json('provenance')->nullable();
            $table->timestamp('ingested_at')->useCurrent();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('l6_social_attribution_events');
    }
};
