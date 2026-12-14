<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6 virtual gifts: admin-editable catalog (localized names like
 * specializations) and immutable-ish gift transactions. Money moves
 * through the Phase 3 double-entry ledger; the transaction row keeps
 * the price/commission snapshot and links the journal + earning.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gifts', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name_en');
            $table->string('name_ne')->nullable();
            $table->string('name_hi')->nullable();
            $table->string('icon')->default('gift'); // Lucide icon name
            $table->string('color', 32)->nullable();
            $table->unsignedBigInteger('price_paisa');
            $table->string('animation')->default('float'); // float|burst|rise|glow
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('gift_transactions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('gift_id')->constrained('gifts')->restrictOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('astrologer_profile_id')->constrained('astrologer_profiles')->cascadeOnDelete();
            $table->foreignId('live_session_id')->nullable()->constrained('live_sessions')->nullOnDelete();
            $table->unsignedBigInteger('price_snapshot_paisa');
            $table->unsignedBigInteger('commission_paisa')->default(0);
            $table->unsignedBigInteger('astrologer_amount_paisa')->default(0);
            $table->unsignedInteger('commission_percent_bps')->default(0);
            $table->string('idempotency_key')->unique();
            $table->string('status')->default('pending')->index(); // pending|completed|failed
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('astrologer_earning_id')->nullable()->constrained('astrologer_earnings')->nullOnDelete();
            $table->timestamps();
            $table->index(['astrologer_profile_id', 'created_at']);
            $table->index(['sender_id', 'created_at']);
            $table->index(['live_session_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_transactions');
        Schema::dropIfExists('gifts');
    }
};
