<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit de la boucle d'amelioration continue : chaque decision L6 qui
 * change un etat de recommandation ou prepare un export est tracee ici.
 * Aucune ecriture hors du prefixe l6_ (garde runtime + garde l6:migrate).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('l6_action_audits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('recommendation_id')->index();
            $table->string('strategy_key', 64);
            $table->string('language', 10)->nullable();
            $table->string('target_system', 8)->default('L2'); // L2 consomme via GET contractuel
            $table->string('action', 24); // apply | rollback | auto_apply
            $table->string('status_before', 20);
            $table->string('status_after', 20);
            $table->json('payload')->nullable();        // instantane exact exporte
            $table->string('payload_hash', 64);
            $table->string('contract_version', 40)->default('ytautomation.l6.strategies/v1');
            $table->string('actor', 64)->default('operator');
            $table->text('result')->nullable();
            $table->timestamps();

            $table->unique(
                ['recommendation_id', 'contract_version', 'payload_hash', 'action'],
                'l6_action_audit_idem'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('l6_action_audits');
    }
};
