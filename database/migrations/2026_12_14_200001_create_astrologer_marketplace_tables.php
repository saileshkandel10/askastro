<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 — Astrologer marketplace.
 *
 * Money is integer paisa (BIGINT) + currency code, never floats.
 * Payout bank account numbers are stored encrypted (model cast) and only
 * ever exposed masked. Documents live on the private disk.
 * Only status=approved AND is_active AND is_visible profiles are public.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('astrologer_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('slug')->unique();
            $table->string('display_name')->nullable();
            $table->string('headline')->nullable();
            $table->text('bio')->nullable();
            $table->unsignedSmallInteger('experience_years')->default(0);
            $table->text('qualifications')->nullable();
            $table->string('timezone', 64)->default('Asia/Kathmandu');
            $table->foreignId('country_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 32)->default('draft')->index();
            $table->boolean('is_active')->default(false)->index();
            $table->boolean('is_visible')->default(true);
            $table->string('online_status', 16)->default('offline')->index();
            $table->timestamp('last_seen_at')->nullable();
            $table->unsignedTinyInteger('profile_completion')->default(0);
            $table->timestamp('agreement_accepted_at')->nullable();
            $table->string('agreement_version', 32)->nullable();
            $table->string('payout_method', 32)->nullable();
            $table->string('payout_account_name')->nullable();
            $table->text('payout_account_number')->nullable(); // encrypted at rest
            $table->string('payout_bank_name')->nullable();
            $table->string('payout_branch')->nullable();
            $table->decimal('rating_average', 3, 2)->default(0)->index();
            $table->unsignedInteger('rating_count')->default(0);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();
            $table->index(['status', 'is_active', 'is_visible'], 'astrologer_public_idx');
        });

        Schema::create('astrologer_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('astrologer_profile_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32)->index(); // certificate|identity|payout_proof|other
            $table->string('original_name');
            $table->string('path'); // private disk
            $table->string('mime_type', 128);
            $table->unsignedInteger('size_bytes');
            $table->string('verification_status', 16)->default('pending')->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('specializations', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name_en');
            $table->string('name_ne')->nullable();
            $table->string('name_hi')->nullable();
            $table->string('icon', 64)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('astrologer_specializations', function (Blueprint $table) {
            $table->foreignId('astrologer_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('specialization_id')->constrained()->cascadeOnDelete();
            $table->primary(['astrologer_profile_id', 'specialization_id']);
        });

        Schema::create('astrologer_languages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('astrologer_profile_id')->constrained()->cascadeOnDelete();
            $table->string('language_code', 16)->index();
            $table->string('language_name');
            $table->string('proficiency', 16)->default('fluent');
            $table->unique(['astrologer_profile_id', 'language_code']);
            $table->timestamps();
        });

        Schema::create('astrologer_pricing', function (Blueprint $table) {
            $table->id();
            $table->foreignId('astrologer_profile_id')->constrained()->cascadeOnDelete();
            $table->string('service', 16)->index(); // chat|audio|video
            $table->unsignedBigInteger('rate_paisa');
            $table->string('currency', 3)->default('NPR');
            $table->boolean('is_active')->default(true);
            $table->unique(['astrologer_profile_id', 'service', 'currency']);
            $table->timestamps();
        });

        Schema::create('astrologer_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('astrologer_profile_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('slot_duration_minutes')->default(30);
            $table->unsignedSmallInteger('buffer_minutes')->default(0);
            $table->unsignedSmallInteger('minimum_notice_minutes')->default(60);
            $table->unsignedSmallInteger('max_advance_days')->default(30);
            $table->timestamps();
        });

        Schema::create('astrologer_availability', function (Blueprint $table) {
            $table->id();
            $table->foreignId('astrologer_profile_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday'); // 0=Sunday .. 6=Saturday (Carbon)
            $table->time('start_time');
            $table->time('end_time');
            $table->string('timezone', 64)->default('Asia/Kathmandu');
            $table->boolean('is_break')->default(false);
            $table->index(['astrologer_profile_id', 'weekday']);
            $table->timestamps();
        });

        Schema::create('astrologer_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('astrologer_profile_id')->constrained()->cascadeOnDelete();
            $table->date('date')->index();
            $table->string('type', 16)->default('holiday'); // holiday|custom|break
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->string('timezone', 64)->default('Asia/Kathmandu');
            $table->string('reason')->nullable();
            $table->index(['astrologer_profile_id', 'date']);
            $table->timestamps();
        });

        Schema::create('astrologer_status_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('astrologer_profile_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32)->index();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->timestamps();
        });

        Schema::create('pricing_rules', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 16)->index(); // global|service|country|astrologer|promotional
            $table->string('service', 16)->nullable()->index();
            $table->foreignId('country_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('astrologer_profile_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('rate_paisa');
            $table->string('currency', 3)->default('NPR');
            $table->integer('priority')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::create('pricing_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('astrologer_profile_id')->constrained()->cascadeOnDelete();
            $table->string('service', 16);
            $table->unsignedBigInteger('rate_paisa');
            $table->string('currency', 3)->default('NPR');
            $table->decimal('commission_percent', 5, 2);
            $table->string('resolved_scope', 16);
            $table->json('provenance')->nullable();
            $table->nullableMorphs('subject');
            $table->timestamps();
        });

        Schema::create('astrologer_slot_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('astrologer_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->string('service', 16);
            $table->timestamp('starts_at')->index(); // UTC
            $table->timestamp('ends_at'); // UTC
            $table->string('status', 16)->default('held')->index(); // held|confirmed|cancelled|expired
            $table->foreignId('pricing_snapshot_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->index(['astrologer_profile_id', 'starts_at', 'ends_at', 'status'], 'slot_reservations_overlap_idx');
        });

        Schema::create('astrologer_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('astrologer_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('consultation_id')->nullable(); // Phase 4 FK added then
            $table->unsignedTinyInteger('rating');
            $table->string('title')->nullable();
            $table->text('body')->nullable();
            $table->string('status', 16)->default('pending')->index();
            $table->timestamps();
            $table->unique(['customer_id', 'consultation_id']);
            $table->index(['astrologer_profile_id', 'status']);
        });

        Schema::create('astrologer_favorites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('astrologer_profile_id')->constrained()->cascadeOnDelete();
            $table->unique(['user_id', 'astrologer_profile_id']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach ([
            'astrologer_favorites', 'astrologer_reviews', 'astrologer_slot_reservations',
            'pricing_snapshots', 'pricing_rules', 'astrologer_status_logs',
            'astrologer_exceptions', 'astrologer_availability', 'astrologer_schedules',
            'astrologer_pricing', 'astrologer_languages', 'astrologer_specializations',
            'specializations', 'astrologer_documents', 'astrologer_profiles',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
