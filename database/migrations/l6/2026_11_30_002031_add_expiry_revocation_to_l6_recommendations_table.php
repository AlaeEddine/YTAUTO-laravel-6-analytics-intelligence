<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additif/compatible: expose expiration and revocation semantics already
 * understood by L2 consumer contract. No existing status values are renamed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('l6_recommendations', function (Blueprint $table) {
            if (! Schema::hasColumn('l6_recommendations', 'expires_at')) {
                $table->timestamp('expires_at')->nullable()->after('applied_at')->index();
            }
            if (! Schema::hasColumn('l6_recommendations', 'revoked_at')) {
                $table->timestamp('revoked_at')->nullable()->after('expires_at')->index();
            }
            if (! Schema::hasColumn('l6_recommendations', 'revocation_reason')) {
                $table->string('revocation_reason', 190)->nullable()->after('revoked_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('l6_recommendations', function (Blueprint $table) {
            foreach (['revocation_reason', 'revoked_at', 'expires_at'] as $col) {
                if (Schema::hasColumn('l6_recommendations', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
