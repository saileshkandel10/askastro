<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 consultation engine (backend core).
 *
 * A consultation_requests row and its consultation_sessions row are created
 * together (session state mirrors request status), so billing, chat, call
 * and dispute records always have a session to attach to, including for
 * rejected/expired requests. Money is ALWAYS integer paisa + currency;
 * all money movement goes through the Phase 3 double-entry ledger.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consultation_requests', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('astrologer_profile_id')->constrained()->restrictOnDelete();
            $t->string('type', 16); // chat|audio|video
            $t->string('mode', 16); // instant|scheduled|free_intro
            $t->timestamp('scheduled_at')->nullable();
            $t->unsignedInteger('estimated_minutes')->nullable();
            // requested|accepted|connecting|active|ending|completed|rejected|cancelled|expired|failed|disputed
            $t->string('status', 24)->default('requested');
            $t->foreignId('pricing_snapshot_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('wallet_hold_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('slot_reservation_id')->nullable()->constrained('astrologer_slot_reservations')->restrictOnDelete();
            $t->text('message')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('accepted_at')->nullable();
            $t->timestamp('rejected_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->text('reject_reason')->nullable();
            $t->timestamp('reminder_sent_at')->nullable();
            $t->json('metadata')->nullable();
            $t->timestamps();
            $t->index(['customer_id', 'status']);
            $t->index(['astrologer_profile_id', 'status']);
            $t->index(['mode', 'status', 'expires_at']);
            $t->index(['mode', 'status', 'scheduled_at']);
        });

        Schema::create('consultation_sessions', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('consultation_request_id')->unique()->constrained()->restrictOnDelete();
            // Denormalized from the request (immutable) for busy-checks,
            // channel authorization and reporting without a join.
            $t->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('astrologer_profile_id')->constrained()->restrictOnDelete();
            $t->string('channel_name')->unique(); // Agora / realtime channel
            $t->string('state', 24)->default('requested');
            $t->timestamp('accepted_at')->nullable();
            $t->timestamp('connecting_at')->nullable();
            $t->timestamp('active_started_at')->nullable();
            $t->timestamp('ending_at')->nullable();
            $t->timestamp('ended_at')->nullable();
            $t->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('end_reason', 64)->nullable();
            $t->unsignedBigInteger('billed_seconds')->default(0);
            $t->bigInteger('gross_paisa')->default(0);
            $t->bigInteger('commission_paisa')->default(0);
            $t->bigInteger('net_paisa')->default(0);
            $t->char('currency', 3)->default('NPR');
            $t->bigInteger('rate_paisa_per_minute')->default(0); // snapshot at creation
            $t->timestamp('last_billed_at')->nullable();
            $t->timestamp('last_heartbeat_at')->nullable();
            $t->timestamp('customer_last_seen_at')->nullable();
            $t->timestamp('astrologer_last_seen_at')->nullable();
            $t->timestamp('low_balance_warned_at')->nullable();
            $t->string('presence_before', 16)->nullable(); // astrologer online_status before busy
            $t->json('metadata')->nullable();
            $t->timestamps();
            $t->index(['astrologer_profile_id', 'state']);
            $t->index(['customer_id', 'state']);
            $t->index(['state', 'last_heartbeat_at']);
            $t->index(['state', 'connecting_at']);
        });

        Schema::create('consultation_participants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('consultation_session_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('role', 16); // customer|astrologer
            $t->timestamp('joined_at')->nullable();
            $t->timestamp('left_at')->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->string('connection_status', 16)->default('invited'); // invited|connected|disconnected|left
            $t->timestamps();
            $t->unique(['consultation_session_id', 'user_id']);
            $t->index(['user_id', 'connection_status']);
        });

        Schema::create('chat_messages', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('consultation_session_id')->constrained()->restrictOnDelete();
            $t->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $t->text('body')->nullable();
            $t->string('type', 16)->default('text'); // text|image|document|system
            $t->uuid('client_uuid')->nullable()->unique(); // client-side dedupe
            $t->timestamp('delivered_at')->nullable();
            $t->timestamp('read_at')->nullable();
            $t->json('metadata')->nullable();
            $t->timestamps();
            $t->index(['consultation_session_id', 'created_at']);
            $t->index(['sender_id', 'created_at']);
        });

        Schema::create('chat_attachments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('chat_message_id')->constrained()->cascadeOnDelete();
            $t->string('disk', 32)->default('private');
            $t->string('path');
            $t->string('original_name');
            $t->string('mime', 128);
            $t->unsignedBigInteger('size'); // bytes
            $t->timestamps();
        });

        Schema::create('call_sessions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('consultation_session_id')->constrained()->restrictOnDelete();
            $t->string('provider', 32)->default('agora');
            $t->string('channel_name');
            $t->string('provider_ref')->nullable()->index();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('ended_at')->nullable();
            $t->unsignedBigInteger('duration_seconds')->nullable();
            $t->string('status', 24)->default('pending'); // pending|active|ended|failed
            $t->json('metadata')->nullable();
            $t->timestamps();
            $t->index(['consultation_session_id', 'status']);
            $t->index('channel_name');
        });

        Schema::create('call_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('call_session_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('consultation_session_id')->constrained()->restrictOnDelete();
            $t->string('source', 16); // provider|client|system
            $t->string('event_type', 64);
            $t->json('payload')->nullable();
            $t->string('idempotency_key')->nullable()->unique();
            $t->timestamps();
            $t->index(['consultation_session_id', 'event_type']);
            $t->index(['call_session_id', 'created_at']);
        });

        Schema::create('session_billing_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('consultation_session_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('period_index'); // 1-based billing period
            $t->timestamp('period_start');
            $t->timestamp('period_end');
            $t->unsignedInteger('seconds');
            $t->bigInteger('rate_paisa_per_minute');
            $t->bigInteger('amount_paisa');
            $t->string('status', 16)->default('accrued'); // accrued|captured|released|refunded
            $t->foreignId('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('wallet_hold_id')->nullable()->constrained()->restrictOnDelete();
            $t->json('metadata')->nullable();
            $t->timestamps();
            $t->unique(['consultation_session_id', 'period_index']);
            $t->index(['consultation_session_id', 'status']);
        });

        Schema::create('session_summaries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('consultation_session_id')->unique()->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('duration_seconds')->default(0);
            $t->bigInteger('gross_paisa')->default(0);
            $t->bigInteger('commission_paisa')->default(0);
            $t->bigInteger('net_paisa')->default(0);
            $t->foreignId('invoice_id')->nullable()->constrained()->restrictOnDelete();
            $t->text('astrologer_notes')->nullable();
            $t->text('customer_summary')->nullable();
            $t->timestamps();
        });

        Schema::create('consultation_reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('consultation_session_id')->unique()->constrained()->restrictOnDelete();
            $t->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('astrologer_profile_id')->constrained()->restrictOnDelete();
            $t->unsignedTinyInteger('rating'); // 1-5, validated in service layer
            $t->text('body')->nullable();
            $t->string('status', 16)->default('published'); // published|pending|rejected
            $t->timestamps();
            $t->index(['astrologer_profile_id', 'status']);
            $t->index(['customer_id', 'created_at']);
        });

        Schema::create('consultation_disputes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('consultation_session_id')->constrained()->restrictOnDelete();
            $t->foreignId('raised_by')->constrained('users')->restrictOnDelete();
            $t->string('reason', 128);
            $t->text('details')->nullable();
            $t->string('status', 16)->default('open'); // open|under_review|resolved|rejected
            $t->text('resolution')->nullable();
            $t->bigInteger('refund_paisa')->default(0);
            $t->foreignId('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('resolved_at')->nullable();
            $t->json('metadata')->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at']);
            $t->index(['raised_by', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultation_disputes');
        Schema::dropIfExists('consultation_reviews');
        Schema::dropIfExists('session_summaries');
        Schema::dropIfExists('session_billing_logs');
        Schema::dropIfExists('call_events');
        Schema::dropIfExists('call_sessions');
        Schema::dropIfExists('chat_attachments');
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('consultation_participants');
        Schema::dropIfExists('consultation_sessions');
        Schema::dropIfExists('consultation_requests');
    }
};
