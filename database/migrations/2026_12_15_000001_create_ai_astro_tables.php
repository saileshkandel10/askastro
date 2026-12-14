<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6 (Module A) — AI Astro: conversations, messages, provider usage
 * logs, subscription plans and subscriptions. Money is integer paisa;
 * wallet movements themselves live in the Phase 3 ledger (journal_entry_id
 * references only). No provider API key or fabricated answer is stored here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_conversations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('birth_profile_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('second_birth_profile_id')->nullable()->constrained('birth_profiles')->nullOnDelete();
            $table->string('topic', 48)->default('general');
            $table->string('language', 8)->default('en'); // en | ne | hi
            $table->string('title')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'updated_at']);
        });

        Schema::create('ai_subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug', 64)->unique();
            $table->text('description')->nullable();
            $table->unsignedBigInteger('price_paisa')->default(0);
            $table->string('currency', 3)->default('NPR');
            $table->unsignedInteger('duration_days')->default(30);
            // Messages included per Asia/Kathmandu day; null = no daily cap
            // from the plan (the global ai.daily_cap still applies).
            $table->unsignedInteger('daily_allowance')->nullable();
            // Messages included over the whole subscription; null = unlimited.
            $table->unsignedInteger('total_allowance')->nullable();
            $table->boolean('premium')->default(false);
            $table->boolean('active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('ai_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('ai_subscription_plans')->restrictOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('status', 24)->default('active'); // active | expired | cancelled
            $table->unsignedBigInteger('price_snapshot_paisa')->default(0);
            $table->string('currency', 3)->default('NPR');
            // Idempotency / payment reference supplied by the client (uuid).
            $table->string('payment_reference', 128)->unique();
            $table->foreignId('journal_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'status', 'ends_at']);
        });

        Schema::create('ai_messages', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('conversation_id')->constrained('ai_conversations')->cascadeOnDelete();
            $table->string('role', 16); // user | assistant | system
            $table->longText('content');
            $table->string('topic', 48)->nullable();
            $table->string('feedback', 8)->nullable(); // up | down (assistant only)
            $table->unsignedInteger('prompt_tokens')->nullable();
            $table->unsignedInteger('completion_tokens')->nullable();
            $table->unsignedInteger('total_tokens')->nullable();
            $table->boolean('tokens_estimated')->default(false);
            $table->unsignedBigInteger('charged_paisa')->default(0);
            $table->string('charge_source', 16)->default('none'); // free | paid | subscription | none
            $table->string('provider', 64)->nullable();
            $table->string('model', 128)->nullable();
            $table->string('status', 16)->default('completed'); // pending | completed | failed
            $table->json('safeguard_flags')->nullable();
            // Client-generated uuid: idempotency key for the send + wallet debit.
            $table->uuid('client_uuid')->nullable()->unique();
            $table->foreignId('subscription_id')->nullable()->constrained('ai_subscriptions')->nullOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['conversation_id', 'id']);
            $table->index(['role', 'status', 'charge_source', 'created_at']);
        });

        Schema::create('ai_usage_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('conversation_id')->nullable()->constrained('ai_conversations')->nullOnDelete();
            $table->string('provider', 64)->nullable();
            $table->string('model', 128)->nullable();
            $table->unsignedInteger('prompt_tokens')->nullable();
            $table->unsignedInteger('completion_tokens')->nullable();
            $table->unsignedInteger('total_tokens')->nullable();
            $table->boolean('tokens_estimated')->default(false);
            $table->unsignedBigInteger('estimated_cost_paisa')->default(0);
            $table->unsignedBigInteger('charged_paisa')->default(0);
            $table->string('source', 16)->default('none'); // free | paid | subscription | none
            $table->unsignedInteger('latency_ms')->nullable();
            $table->string('status', 16); // success | failed | unconfigured
            $table->text('error')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage_logs');
        Schema::dropIfExists('ai_messages');
        Schema::dropIfExists('ai_subscriptions');
        Schema::dropIfExists('ai_subscription_plans');
        Schema::dropIfExists('ai_conversations');
    }
};
