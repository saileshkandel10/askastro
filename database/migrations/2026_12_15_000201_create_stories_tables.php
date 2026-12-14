<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6 Module D — Astrologer Stories.
 *
 * Media lives on a public disk (default `public`, setting stories.disk;
 * point it at `s3` for object storage — media_disk is stored per row so
 * changing the setting never breaks existing URLs). KYC documents stay
 * on the private `local` disk; stories are public marketing content.
 *
 * Expiry: expires_at is set at APPROVAL time (creation time when
 * stories.auto_approve is on), so moderation delay never eats the
 * story's lifetime. Pending/rejected/removed stories have null
 * expires_at and are never public.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('astrologer_profile_id')->constrained('astrologer_profiles')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('media_type', 16); // photo | video
            $table->string('media_disk', 32)->default('public');
            $table->string('media_path');
            $table->string('thumbnail_path')->nullable();
            $table->string('caption', 1000)->nullable();
            $table->string('status', 16)->default('pending')->index(); // pending|approved|rejected|removed
            $table->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('moderation_reason', 500)->nullable();
            $table->timestamp('moderated_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->unsignedBigInteger('view_count')->default(0);
            $table->timestamps();
            $table->index(['status', 'expires_at']);
            $table->index(['astrologer_profile_id', 'status', 'created_at']);
        });

        Schema::create('story_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('story_id')->constrained('stories')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('viewer_token', 64)->nullable();
            $table->timestamps();
            // NULLs are distinct in MySQL/SQLite unique indexes, so the
            // auth pair and the guest-token pair dedupe independently.
            $table->unique(['story_id', 'user_id']);
            $table->unique(['story_id', 'viewer_token']);
        });

        Schema::create('story_reactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('story_id')->constrained('stories')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('reaction', 16); // like | heart | pray
            $table->timestamps();
            $table->unique(['story_id', 'user_id', 'reaction']);
            $table->index(['story_id', 'reaction']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('story_reactions');
        Schema::dropIfExists('story_views');
        Schema::dropIfExists('stories');
    }
};
