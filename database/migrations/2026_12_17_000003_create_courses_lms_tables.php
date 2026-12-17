<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 9 — Courses / LMS.
 *
 * No courses are seeded as real offerings; only editable category names.
 * Money is integer paisa and moves only through the Phase 3 ledger
 * (wallet debit -> instructor pending earnings + platform commission,
 * snapshotted on the enrollment). Instructor KYC and lesson files live
 * on the private disk; payout details are encrypted at rest. Quiz
 * correct answers are stored server-side only and never serialized to
 * students before submission. Certificates carry a public verification
 * code. Uploaded video is served through an authorized streaming
 * endpoint (range support); external YouTube/Vimeo embeds are NOT
 * access-controlled by us and are documented as such.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('name_en');
            $table->string('name_ne')->nullable();
            $table->string('name_hi')->nullable();
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();
            $table->text('description_hi')->nullable();
            $table->string('icon', 60)->nullable();
            $table->unsignedInteger('commission_percent_bps')->nullable(); // category override
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('course_instructors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            // draft|submitted|under_review|needs_correction|approved|rejected|suspended
            $table->string('status', 24)->default('draft')->index();
            $table->string('display_name')->nullable();
            $table->string('slug', 120)->nullable()->unique();
            $table->string('headline')->nullable();
            $table->text('bio')->nullable();
            $table->json('expertise')->nullable();
            $table->json('languages')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone', 32)->nullable();
            $table->string('payout_method', 40)->nullable();
            $table->text('payout_details')->nullable(); // encrypted cast
            $table->unsignedInteger('commission_percent_bps')->nullable(); // instructor override
            $table->timestamp('terms_accepted_at')->nullable();
            $table->string('terms_version', 20)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_reason')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamps();
        });

        Schema::create('course_instructor_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('instructor_id')->constrained('course_instructors')->cascadeOnDelete();
            $table->string('type', 40); // identity|certificate|other
            $table->string('disk', 32)->default('local'); // private
            $table->string('path');
            $table->string('original_name')->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->string('status', 20)->default('uploaded');
            $table->timestamps();
        });

        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('instructor_id')->constrained('course_instructors')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('course_categories')->restrictOnDelete();
            $table->string('slug', 180)->unique();
            $table->string('title_en');
            $table->string('title_ne')->nullable();
            $table->string('title_hi')->nullable();
            $table->string('subtitle_en')->nullable();
            $table->string('subtitle_ne')->nullable();
            $table->string('subtitle_hi')->nullable();
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();
            $table->text('description_hi')->nullable();
            $table->text('outcomes_en')->nullable();
            $table->text('outcomes_ne')->nullable();
            $table->text('outcomes_hi')->nullable();
            $table->text('requirements_en')->nullable();
            $table->text('requirements_ne')->nullable();
            $table->text('requirements_hi')->nullable();
            $table->string('thumbnail_disk', 32)->nullable();
            $table->string('thumbnail_path')->nullable();
            // none|upload|external — external trailer is a public embed.
            $table->string('trailer_type', 16)->default('none');
            $table->string('trailer_disk', 32)->nullable();
            $table->string('trailer_path')->nullable();
            $table->string('trailer_url', 1000)->nullable();
            $table->string('difficulty', 16)->default('beginner'); // beginner|intermediate|advanced|all_levels
            $table->string('language', 8)->default('en'); // en|ne|hi
            $table->unsignedBigInteger('price_paisa')->default(0); // 0 = free
            $table->unsignedBigInteger('compare_price_paisa')->nullable();
            $table->string('currency', 3)->default('NPR');
            // draft|submitted|under_review|changes_requested|approved|rejected|published|unpublished
            $table->string('status', 24)->default('draft')->index();
            $table->text('moderation_reason')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('published_at')->nullable();
            // Certificate configuration (per course).
            $table->boolean('certificate_enabled')->default(true);
            $table->unsignedInteger('certificate_min_progress_percent')->default(100);
            $table->boolean('certificate_requires_quiz_pass')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->index(['category_id', 'status', 'sort_order'], 'courses_cat_status_idx');
            $table->index(['instructor_id', 'status'], 'courses_instructor_status_idx');
        });

        Schema::create('course_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->string('title_en');
            $table->string('title_ne')->nullable();
            $table->string('title_hi')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->index(['course_id', 'sort_order'], 'course_sections_idx');
        });

        Schema::create('course_lessons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('section_id')->constrained('course_sections')->cascadeOnDelete();
            $table->string('title_en');
            $table->string('title_ne')->nullable();
            $table->string('title_hi')->nullable();
            // video_upload|video_external|pdf|text|assignment|quiz
            $table->string('type', 20)->index();
            $table->boolean('is_preview')->default(false)->index();
            $table->integer('sort_order')->default(0);
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->longText('content_en')->nullable();
            $table->longText('content_ne')->nullable();
            $table->longText('content_hi')->nullable();
            // Uploaded video / PDF: private disk, authorized streaming/download.
            $table->string('file_disk', 32)->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_original_name')->nullable();
            $table->string('file_mime', 100)->nullable();
            $table->unsignedBigInteger('file_size_bytes')->nullable();
            // External embed (YouTube/Vimeo whitelist). Not access-controlled.
            $table->string('external_url', 1000)->nullable();
            $table->string('external_provider', 16)->nullable(); // youtube|vimeo
            $table->string('external_id', 80)->nullable();
            $table->unsignedInteger('assignment_max_score')->default(100);
            $table->timestamps();
            $table->index(['course_id', 'section_id', 'sort_order'], 'course_lessons_idx');
        });

        Schema::create('course_quizzes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lesson_id')->unique()->constrained('course_lessons')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->unsignedInteger('pass_percent')->default(70);
            $table->unsignedInteger('max_attempts')->nullable(); // null = unlimited
            $table->boolean('show_answers_after_submit')->default(true);
            $table->timestamps();
        });

        Schema::create('course_quiz_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained('course_quizzes')->cascadeOnDelete();
            $table->text('question_en');
            $table->text('question_ne')->nullable();
            $table->text('question_hi')->nullable();
            $table->string('type', 16)->default('single'); // single|multiple|true_false
            $table->unsignedInteger('points')->default(1);
            $table->text('explanation_en')->nullable();
            $table->text('explanation_ne')->nullable();
            $table->text('explanation_hi')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->index(['quiz_id', 'sort_order'], 'course_quiz_q_idx');
        });

        Schema::create('course_quiz_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained('course_quiz_questions')->cascadeOnDelete();
            $table->text('text_en');
            $table->text('text_ne')->nullable();
            $table->text('text_hi')->nullable();
            // Server-side only: never serialized to students pre-submit.
            $table->boolean('is_correct')->default(false);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('course_enrollments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('instructor_id')->constrained('course_instructors')->restrictOnDelete();
            // active|completed|refunded|revoked
            $table->string('status', 16)->default('active')->index();
            // Money snapshot at enrollment time (integer paisa).
            $table->unsignedBigInteger('price_paisa')->default(0);
            $table->unsignedInteger('commission_percent_bps')->default(0);
            $table->string('commission_scope', 20)->default('global'); // instructor|category|global
            $table->unsignedBigInteger('commission_paisa')->default(0);
            $table->unsignedBigInteger('instructor_net_paisa')->default(0);
            $table->string('currency', 3)->default('NPR');
            $table->foreignId('earning_id')->nullable()->constrained('astrologer_earnings')->nullOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->unsignedInteger('progress_percent')->default(0);
            $table->foreignId('last_lesson_id')->nullable()->constrained('course_lessons')->nullOnDelete();
            $table->timestamp('enrolled_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->text('refund_reason')->nullable();
            $table->string('idempotency_key', 140)->nullable()->unique();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status'], 'course_enroll_user_idx');
            $table->index(['course_id', 'status'], 'course_enroll_course_idx');
        });

        Schema::create('course_lesson_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrollment_id')->constrained('course_enrollments')->cascadeOnDelete();
            $table->foreignId('lesson_id')->constrained('course_lessons')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->string('status', 16)->default('in_progress'); // in_progress|completed
            $table->unsignedInteger('last_position_seconds')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['enrollment_id', 'lesson_id'], 'course_progress_unique');
        });

        Schema::create('course_quiz_attempts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('enrollment_id')->constrained('course_enrollments')->cascadeOnDelete();
            $table->foreignId('quiz_id')->constrained('course_quizzes')->cascadeOnDelete();
            $table->foreignId('lesson_id')->constrained('course_lessons')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('attempt_number')->default(1);
            $table->unsignedInteger('score_percent')->default(0);
            $table->unsignedInteger('points_earned')->default(0);
            $table->unsignedInteger('points_total')->default(0);
            $table->boolean('passed')->default(false)->index();
            $table->json('answers')->nullable(); // {question_id: [option_id,...]}
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->index(['enrollment_id', 'quiz_id'], 'course_attempt_idx');
        });

        Schema::create('course_assignment_submissions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('enrollment_id')->constrained('course_enrollments')->cascadeOnDelete();
            $table->foreignId('lesson_id')->constrained('course_lessons')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->text('content')->nullable();
            $table->string('file_disk', 32)->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_original_name')->nullable();
            // submitted|graded|needs_resubmission
            $table->string('status', 24)->default('submitted')->index();
            $table->unsignedInteger('score')->nullable();
            $table->unsignedInteger('max_score')->default(100);
            $table->text('feedback')->nullable();
            $table->foreignId('graded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('graded_at')->nullable();
            $table->timestamps();
            $table->index(['enrollment_id', 'lesson_id'], 'course_assign_idx');
        });

        Schema::create('course_certificates', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('enrollment_id')->unique()->constrained('course_enrollments')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->string('verification_code', 40)->unique();
            $table->string('student_name');
            $table->string('course_title');
            $table->string('instructor_name')->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('course_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('enrollment_id')->nullable()->constrained('course_enrollments')->nullOnDelete();
            $table->unsignedInteger('rating'); // 1..5
            $table->string('title')->nullable();
            $table->text('body')->nullable();
            $table->string('status', 16)->default('published')->index(); // published|hidden
            $table->timestamps();
            $table->unique(['course_id', 'user_id'], 'course_review_unique');
        });

        Schema::create('course_refunds', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('enrollment_id')->constrained('course_enrollments')->cascadeOnDelete();
            $table->unsignedBigInteger('amount_paisa');
            $table->string('reason')->nullable();
            $table->json('breakdown')->nullable();
            $table->string('idempotency_key', 140)->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('course_review_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->text('note')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['course_id', 'created_at'], 'course_events_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_review_events');
        Schema::dropIfExists('course_refunds');
        Schema::dropIfExists('course_reviews');
        Schema::dropIfExists('course_certificates');
        Schema::dropIfExists('course_assignment_submissions');
        Schema::dropIfExists('course_quiz_attempts');
        Schema::dropIfExists('course_lesson_progress');
        Schema::dropIfExists('course_enrollments');
        Schema::dropIfExists('course_quiz_options');
        Schema::dropIfExists('course_quiz_questions');
        Schema::dropIfExists('course_quizzes');
        Schema::dropIfExists('course_lessons');
        Schema::dropIfExists('course_sections');
        Schema::dropIfExists('courses');
        Schema::dropIfExists('course_instructor_documents');
        Schema::dropIfExists('course_instructors');
        Schema::dropIfExists('course_categories');
    }
};
