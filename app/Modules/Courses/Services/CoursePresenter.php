<?php

namespace App\Modules\Courses\Services;

use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseAssignmentSubmission;
use App\Modules\Courses\Models\CourseCategory;
use App\Modules\Courses\Models\CourseCertificate;
use App\Modules\Courses\Models\CourseEnrollment;
use App\Modules\Courses\Models\CourseInstructor;
use App\Modules\Courses\Models\CourseLesson;
use App\Modules\Courses\Models\CourseQuiz;
use App\Modules\Courses\Models\CourseQuizAttempt;
use App\Modules\Courses\Models\CourseReview;
use App\Modules\Courses\Models\CourseSection;

/**
 * Shared web/API shapes. Payout details are only ever masked. Quiz
 * correct answers and explanations are included ONLY in manage mode
 * (instructor/admin) or in a post-submit attempt result when the quiz
 * allows it — never in catalog/learn payloads.
 */
class CoursePresenter
{
    public static function category(CourseCategory $c, bool $admin = false): array
    {
        $base = [
            'id' => $c->id, 'slug' => $c->slug,
            'name' => $c->localizedName(), 'description' => $c->localizedDescription(),
            'icon' => $c->icon, 'sort_order' => $c->sort_order, 'is_active' => $c->is_active,
        ];
        if ($admin) {
            $base += [
                'name_en' => $c->name_en, 'name_ne' => $c->name_ne, 'name_hi' => $c->name_hi,
                'description_en' => $c->description_en, 'description_ne' => $c->description_ne, 'description_hi' => $c->description_hi,
                'commission_percent_bps' => $c->commission_percent_bps,
                'courses_count' => $c->courses_count ?? null,
            ];
        }

        return $base;
    }

    public static function instructor(CourseInstructor $i, bool $admin = false, bool $self = false): array
    {
        $base = [
            'id' => $i->id, 'user_id' => $i->user_id, 'status' => $i->status,
            'display_name' => $i->display_name, 'slug' => $i->slug,
            'headline' => $i->headline, 'bio' => $i->bio,
            'expertise' => $i->expertise ?? [], 'languages' => $i->languages ?? [],
        ];
        if ($admin || $self) {
            $base += [
                'contact_email' => $i->contact_email, 'contact_phone' => $i->contact_phone,
                'payout_method' => $i->payout_method,
                'payout_details_masked' => $i->maskedPayoutDetails(),
                'commission_percent_bps' => $i->commission_percent_bps,
                'terms_accepted_at' => $i->terms_accepted_at?->toIso8601String(),
                'terms_version' => $i->terms_version,
                'submitted_at' => $i->submitted_at?->toIso8601String(),
                'review_reason' => $i->review_reason,
                'reviewed_at' => $i->reviewed_at?->toIso8601String(),
                'documents' => $i->relationLoaded('documents') ? $i->documents->map(fn ($d) => [
                    'id' => $d->id, 'type' => $d->type, 'original_name' => $d->original_name,
                    'mime' => $d->mime, 'size_bytes' => $d->size_bytes, 'status' => $d->status,
                    'created_at' => $d->created_at?->toIso8601String(),
                ])->all() : [],
            ];
        }
        if ($admin && $i->relationLoaded('user') && $i->user) {
            $base['user'] = ['id' => $i->user->id, 'name' => $i->user->name, 'email' => $i->user->email];
        }

        return $base;
    }

    /**
     * @param  array{manage?:bool,learn?:bool,progress?:array<int,string>,file_url?:callable}  $options
     */
    public static function course(Course $c, array $options = []): array
    {
        $manage = $options['manage'] ?? false;
        $base = [
            'id' => $c->id, 'slug' => $c->slug, 'status' => $c->status,
            'instructor_id' => $c->instructor_id, 'category_id' => $c->category_id,
            'instructor' => $c->relationLoaded('instructor') && $c->instructor
                ? self::instructor($c->instructor, $manage) : null,
            'category' => $c->relationLoaded('category') && $c->category ? self::category($c->category, $manage) : null,
            'title' => $c->localizedTitle(),
            'subtitle' => $c->localized('subtitle'),
            'description' => $c->localizedDescription(),
            'outcomes' => $c->localized('outcomes'),
            'requirements' => $c->localized('requirements'),
            'thumbnail_url' => $c->thumbnailUrl(),
            'trailer_type' => $c->trailer_type,
            'trailer_url' => $c->trailer_type === 'external' ? $c->trailer_url : null,
            'trailer_embed_url' => $c->trailer_type === 'external'
                ? self::embedUrl($c->trailer_url) : null,
            'difficulty' => $c->difficulty, 'language' => $c->language,
            'price_paisa' => $c->price_paisa, 'compare_price_paisa' => $c->compare_price_paisa,
            'currency' => $c->currency, 'is_free' => $c->isFree(),
            'certificate_enabled' => $c->certificate_enabled,
            'certificate_min_progress_percent' => $c->certificate_min_progress_percent,
            'certificate_requires_quiz_pass' => $c->certificate_requires_quiz_pass,
            'lessons_count' => $c->lessons_count ?? ($c->relationLoaded('lessons') ? $c->lessons->count() : null),
            'enrollments_count' => $c->enrollments_count ?? null,
            'rating_avg' => isset($c->rating_avg) && $c->rating_avg !== null ? round((float) $c->rating_avg, 2) : null,
            'reviews_count' => $c->reviews_count ?? null,
            'published_at' => $c->published_at?->toIso8601String(),
            'sections' => $c->relationLoaded('sections')
                ? $c->sections->map(fn ($s) => self::section($s, $options))->all() : [],
            'reviews' => $c->relationLoaded('reviews')
                ? $c->reviews->map(fn ($r) => self::review($r))->all() : [],
        ];
        if ($manage) {
            $base += [
                'title_en' => $c->title_en, 'title_ne' => $c->title_ne, 'title_hi' => $c->title_hi,
                'subtitle_en' => $c->subtitle_en, 'subtitle_ne' => $c->subtitle_ne, 'subtitle_hi' => $c->subtitle_hi,
                'description_en' => $c->description_en, 'description_ne' => $c->description_ne, 'description_hi' => $c->description_hi,
                'outcomes_en' => $c->outcomes_en, 'outcomes_ne' => $c->outcomes_ne, 'outcomes_hi' => $c->outcomes_hi,
                'requirements_en' => $c->requirements_en, 'requirements_ne' => $c->requirements_ne, 'requirements_hi' => $c->requirements_hi,
                'trailer_url_raw' => $c->trailer_url,
                'moderation_reason' => $c->moderation_reason,
                'submitted_at' => $c->submitted_at?->toIso8601String(),
                'reviewed_at' => $c->reviewed_at?->toIso8601String(),
                'sort_order' => $c->sort_order,
                'events' => $c->relationLoaded('events') ? $c->events->map(fn ($e) => [
                    'from_status' => $e->from_status, 'to_status' => $e->to_status, 'note' => $e->note,
                    'actor' => $e->relationLoaded('actor') && $e->actor ? $e->actor->name : null,
                    'created_at' => $e->created_at?->toIso8601String(),
                ])->all() : [],
            ];
        }

        return $base;
    }

    public static function section(CourseSection $s, array $options = []): array
    {
        $base = [
            'id' => $s->id, 'course_id' => $s->course_id,
            'title' => $s->localizedTitle(), 'sort_order' => $s->sort_order,
            'lessons' => $s->relationLoaded('lessons')
                ? $s->lessons->map(fn ($l) => self::lesson($l, $options))->all() : [],
        ];
        if ($options['manage'] ?? false) {
            $base += ['title_en' => $s->title_en, 'title_ne' => $s->title_ne, 'title_hi' => $s->title_hi];
        }

        return $base;
    }

    /**
     * Public mode: title/type/preview only. Learn mode (enrolled or
     * preview-accessible): content + embed + signed file URL. Manage
     * mode: everything including quiz answers.
     */
    public static function lesson(CourseLesson $l, array $options = []): array
    {
        $manage = $options['manage'] ?? false;
        $learn = $options['learn'] ?? false;
        $accessible = $manage || $learn || $l->is_preview;
        $base = [
            'id' => $l->id, 'course_id' => $l->course_id, 'section_id' => $l->section_id,
            'title' => $l->localizedTitle(), 'type' => $l->type,
            'is_preview' => $l->is_preview, 'sort_order' => $l->sort_order,
            'duration_seconds' => $l->duration_seconds,
            'progress_status' => $options['progress'][$l->id] ?? null,
        ];
        if ($accessible) {
            $fileUrl = isset($options['file_url']) ? ($options['file_url'])($l) : null;
            $base += [
                'content' => $l->localizedContent(),
                'embed_url' => $l->embedUrl(),
                'external_provider' => $l->external_provider,
                'file_url' => $fileUrl,
                'file_original_name' => $l->file_original_name,
                'assignment_max_score' => $l->assignment_max_score,
                'quiz' => $l->relationLoaded('quiz') && $l->quiz
                    ? self::quiz($l->quiz, $manage) : null,
            ];
        }
        if ($manage) {
            $base += [
                'title_en' => $l->title_en, 'title_ne' => $l->title_ne, 'title_hi' => $l->title_hi,
                'content_en' => $l->content_en, 'content_ne' => $l->content_ne, 'content_hi' => $l->content_hi,
                'external_url' => $l->external_url,
                'has_file' => (bool) $l->file_path,
                'file_mime' => $l->file_mime, 'file_size_bytes' => $l->file_size_bytes,
            ];
        }

        return $base;
    }

    /** Correct answers only in manage mode. */
    public static function quiz(CourseQuiz $q, bool $manage = false): array
    {
        return [
            'id' => $q->id, 'lesson_id' => $q->lesson_id,
            'pass_percent' => $q->pass_percent, 'max_attempts' => $q->max_attempts,
            'show_answers_after_submit' => $q->show_answers_after_submit,
            'questions' => $q->relationLoaded('questions') ? $q->questions->map(fn ($question) => [
                'id' => $question->id,
                'question' => $question->localizedQuestion(),
                'type' => $question->type, 'points' => $question->points,
                'explanation' => $manage ? $question->localizedExplanation() : null,
                'options' => $question->relationLoaded('options') ? $question->options->map(fn ($option) => array_filter([
                    'id' => $option->id,
                    'text' => $option->localizedText(),
                    'is_correct' => $manage ? $option->is_correct : null,
                ], fn ($v) => $v !== null))->all() : [],
            ] + ($manage ? [
                'question_en' => $question->question_en, 'question_ne' => $question->question_ne, 'question_hi' => $question->question_hi,
                'explanation_en' => $question->explanation_en, 'explanation_ne' => $question->explanation_ne, 'explanation_hi' => $question->explanation_hi,
            ] : []))->all() : [],
        ];
    }

    public static function enrollment(CourseEnrollment $e, bool $admin = false): array
    {
        $base = [
            'id' => $e->id, 'uuid' => $e->uuid, 'status' => $e->status,
            'user_id' => $e->user_id, 'course_id' => $e->course_id,
            'price_paisa' => $e->price_paisa, 'currency' => $e->currency,
            'progress_percent' => $e->progress_percent,
            'last_lesson_id' => $e->last_lesson_id,
            'enrolled_at' => $e->enrolled_at?->toIso8601String(),
            'completed_at' => $e->completed_at?->toIso8601String(),
            'refunded_at' => $e->refunded_at?->toIso8601String(),
            'course' => $e->relationLoaded('course') && $e->course ? self::course($e->course) : null,
            'certificate' => $e->relationLoaded('certificate') && $e->certificate && ! $e->certificate->revoked_at
                ? self::certificate($e->certificate) : null,
        ];
        if ($admin) {
            $base += [
                'commission_percent_bps' => $e->commission_percent_bps,
                'commission_scope' => $e->commission_scope,
                'commission_paisa' => $e->commission_paisa,
                'instructor_net_paisa' => $e->instructor_net_paisa,
                'refund_reason' => $e->refund_reason,
                'student' => $e->relationLoaded('user') && $e->user
                    ? ['id' => $e->user->id, 'name' => $e->user->name, 'email' => $e->user->email] : null,
            ];
        }

        return $base;
    }

    /** Post-submit result; correct answers only if the quiz allows showing them. */
    public static function attempt(CourseQuizAttempt $a): array
    {
        $quiz = $a->relationLoaded('quiz') ? $a->quiz : $a->quiz()->with('questions.options')->first();
        $showAnswers = $quiz?->show_answers_after_submit ?? false;

        return [
            'id' => $a->id, 'uuid' => $a->uuid,
            'quiz_id' => $a->quiz_id, 'lesson_id' => $a->lesson_id,
            'attempt_number' => $a->attempt_number,
            'score_percent' => $a->score_percent,
            'points_earned' => $a->points_earned, 'points_total' => $a->points_total,
            'passed' => $a->passed, 'answers' => $a->answers,
            'submitted_at' => $a->submitted_at?->toIso8601String(),
            'results' => $showAnswers && $quiz ? $quiz->questions->map(fn ($question) => [
                'question_id' => $question->id,
                'correct_option_ids' => $question->options->where('is_correct', true)->pluck('id')->values()->all(),
                'explanation' => $question->localizedExplanation(),
            ])->all() : [],
        ];
    }

    public static function submission(CourseAssignmentSubmission $s, bool $manage = false): array
    {
        return [
            'id' => $s->id, 'uuid' => $s->uuid,
            'enrollment_id' => $s->enrollment_id, 'lesson_id' => $s->lesson_id,
            'content' => $s->content, 'status' => $s->status,
            'score' => $s->score, 'max_score' => $s->max_score,
            'feedback' => $s->feedback,
            'file_original_name' => $s->file_original_name,
            'has_file' => (bool) $s->file_path,
            'student' => $manage && $s->relationLoaded('user') && $s->user
                ? ['id' => $s->user->id, 'name' => $s->user->name, 'email' => $s->user->email] : null,
            'lesson_title' => $s->relationLoaded('lesson') && $s->lesson ? $s->lesson->localizedTitle() : null,
            'course_title' => $s->relationLoaded('lesson') && $s->lesson?->relationLoaded('course')
                ? $s->lesson->course->localizedTitle() : null,
            'graded_at' => $s->graded_at?->toIso8601String(),
            'created_at' => $s->created_at?->toIso8601String(),
        ];
    }

    public static function certificate(CourseCertificate $c): array
    {
        return [
            'id' => $c->id, 'uuid' => $c->uuid,
            'verification_code' => $c->verification_code,
            'student_name' => $c->student_name,
            'course_title' => $c->course_title,
            'instructor_name' => $c->instructor_name,
            'issued_at' => $c->issued_at?->toIso8601String(),
            'revoked_at' => $c->revoked_at?->toIso8601String(),
            'course' => $c->relationLoaded('course') && $c->course ? self::course($c->course) : null,
        ];
    }

    public static function review(CourseReview $r): array
    {
        return [
            'id' => $r->id, 'course_id' => $r->course_id, 'user_id' => $r->user_id,
            'rating' => $r->rating, 'title' => $r->title, 'body' => $r->body,
            'status' => $r->status,
            'student_name' => $r->relationLoaded('user') && $r->user ? $r->user->name : null,
            'created_at' => $r->created_at?->toIso8601String(),
        ];
    }

    private static function embedUrl(?string $url): ?string
    {
        if (! $url) {
            return null;
        }
        $parsed = CourseCatalogService::parseExternalVideoUrl($url);
        if (! $parsed) {
            return null;
        }

        return $parsed['provider'] === 'vimeo'
            ? 'https://player.vimeo.com/video/'.$parsed['id']
            : 'https://www.youtube-nocookie.com/embed/'.$parsed['id'];
    }
}
