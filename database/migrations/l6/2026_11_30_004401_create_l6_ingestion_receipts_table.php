<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Additive idempotent receipt log for inbound attribution/ingestion contracts. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('l6_ingestion_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('source_system', 32)->index();
            $table->string('contract', 96)->index();
            $table->string('event_id', 191)->index();
            $table->string('dedupe_key', 191)->unique();
            $table->string('status', 24)->index(); // accepted|duplicate|rejected
            $table->json('meta')->nullable();
            $table->timestamp('received_at')->useCurrent();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('l6_ingestion_receipts');
    }
};
