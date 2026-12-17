<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Retour L2 -> L6 : journal APPEND-ONLY, exclusivement dans le prefixe l6_.
 * Aucune ligne n'ecrit dans l6_recommendations : une approbation humaine
 * ne peut pas etre ecrasee par un evenement consommateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('l6_strategy_feedback', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('recommendation_id')->index();
            $table->string('strategy_key', 64);
            $table->string('language', 10)->nullable();
            $table->string('contract_version', 64);
            $table->string('payload_hash', 64);
            $table->string('event', 16); // received|accepted|rejected|applied|rollback
            $table->string('l2_content_id', 190)->nullable();
            $table->string('l2_content_type', 32)->nullable();
            $table->json('payload');                 // item L6 tel que recu par L2
            $table->json('event_payload')->nullable();
            $table->timestamp('l2_occurred_at')->nullable();
            $table->timestamp('received_at')->useCurrent();
            $table->string('source', 64)->nullable();
            $table->string('actor', 64)->nullable();
            $table->string('event_key', 64)->unique();
            $table->timestamps();

            $table->index(['recommendation_id', 'contract_version', 'payload_hash'], 'l6_feedback_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('l6_strategy_feedback');
    }
};
