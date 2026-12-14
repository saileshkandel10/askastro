<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6 live streaming: sessions hosted by approved astrologers,
 * heartbeat-based viewers (auth + guest), live chat and moderation
 * (mute/ban). Video transport is Agora (Phase 4 credentials); these
 * tables are the system of record for rooms/chat/viewers/replays.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('live_sessions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('astrologer_profile_id')->constrained('astrologer_profiles')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete(); // host user
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('category')->nullable()->index();
            $table->string('language', 10)->default('en');
            $table->string('cover_image')->nullable();
            $table->string('channel_name')->unique(); // Agora channel, server-generated
            $table->string('status')->default('scheduled')->index(); // scheduled|live|ended|cancelled
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('peak_viewers')->default(0);
            $table->unsignedInteger('total_viewers')->default(0);
            $table->unsignedInteger('slow_mode_seconds')->default(0);
            $table->string('replay_url')->nullable();
            $table->string('replay_visibility')->default('none'); // public|followers|none
            $table->string('recording_provider_id')->nullable();
            $table->timestamps();
            $table->index(['status', 'scheduled_at']);
            $table->index(['astrologer_profile_id', 'status']);
        });

        Schema::create('live_viewers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_session_id')->constrained('live_sessions')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('guest_token')->nullable();
            $table->timestamp('joined_at');
            $table->timestamp('last_heartbeat_at');
            $table->timestamp('left_at')->nullable();
            $table->timestamps();
            $table->unique(['live_session_id', 'user_id']);
            $table->unique(['live_session_id', 'guest_token']);
            $table->index(['live_session_id', 'last_heartbeat_at']);
        });

        Schema::create('live_chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_session_id')->constrained('live_sessions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->text('body');
            $table->boolean('is_deleted')->default(false);
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['live_session_id', 'id']);
        });

        Schema::create('live_bans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_session_id')->constrained('live_sessions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('banned_by')->constrained('users')->cascadeOnDelete();
            $table->string('reason')->nullable();
            $table->string('type')->default('ban'); // mute|ban
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->unique(['live_session_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('live_bans');
        Schema::dropIfExists('live_chat_messages');
        Schema::dropIfExists('live_viewers');
        Schema::dropIfExists('live_sessions');
    }
};
