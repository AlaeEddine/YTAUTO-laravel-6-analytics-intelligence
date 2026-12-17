<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Observabilite/autonomie L6 : executions planifiees, jobs, etat, erreurs.
 * Table additive, prefixe l6_* uniquement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('l6_system_runs', function (Blueprint $table) {
            $table->id();
            $table->string('run_uuid', 36)->unique();
            $table->string('component', 64)->index(); // orchestrator|analytics_sync|reporting_sync|learning|export_l2|...
            $table->string('channel_code', 8)->nullable()->index(); // fr|ar|null
            $table->string('trigger', 32)->default('scheduler'); // scheduler|manual|command|retry
            $table->string('status', 24)->default('queued')->index(); // queued|running|completed|failed|blocked|skipped
            $table->unsignedInteger('attempt')->default(1);
            $table->timestamp('scheduled_for')->nullable()->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('next_due_at')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('error_code', 64)->nullable();
            $table->text('error_message')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['component', 'channel_code', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('l6_system_runs');
    }
};
