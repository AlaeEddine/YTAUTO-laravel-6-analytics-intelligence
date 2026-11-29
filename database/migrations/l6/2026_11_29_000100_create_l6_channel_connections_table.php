<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Connexions Google Analytics x2 (projets NOUVEAUX, separes des projets
 * d'upload L4). Credentials + tokens CHIFFRES par chaine (fr/ar).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('l6_channel_connections', function (Blueprint $table) {
            $table->id();
            $table->string('channel_code', 8)->unique();    // fr | ar
            $table->string('google_project_id', 190)->nullable();
            $table->text('client_id')->nullable();          // chiffre
            $table->text('client_secret')->nullable();      // chiffre
            $table->string('youtube_channel_id', 190)->nullable()->index(); // repris de l4_channels
            $table->text('access_token')->nullable();       // chiffre
            $table->text('refresh_token')->nullable();      // chiffre
            $table->timestamp('token_expires_at')->nullable();
            $table->json('scopes_granted')->nullable();
            $table->string('status', 20)->default('pending')->index();
            // pending | connected | expired | revoked | error | disabled
            $table->text('last_error')->nullable();
            $table->timestamp('authorized_at')->nullable();
            $table->timestamp('last_sync_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('l6_channel_connections');
    }
};
