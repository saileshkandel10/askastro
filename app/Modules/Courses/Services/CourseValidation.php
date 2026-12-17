<?php

namespace App\Modules\Courses\Services;

use Illuminate\Validation\Rule;

/** Shared web/API validation rules for Courses. */
class CourseValidation
{
    public static function instructorApplication(): array
    {
        return [
            'display_name' => ['nullable', 'string', 'max:160'],
            'headline' => ['nullable', 'string', 'max:200'],
            'bio' => ['nullable', 'string', 'max:5000'],
            'expertise' => ['nullable', 'array', 'max:20'],
            'expertise.*' => ['string', 'max:80'],
            'languages' => ['nullable', 'array', 'max:10'],
            'languages.*' => [Rule::in(['en', 'ne', 'hi'])],
            'contact_email' => ['nullable', 'email', 'max:160'],
            'contact_phone' => ['nullable', 'string', 'max:32'],
            'payout_method' => ['nullable', 'string', 'max:40'],
            'payout_details' => ['nullable', 'string', 'max:1000'],
            'terms_accepted' => ['nullable', 'boolean'],
        ];
    }

    public static function document(): array
    {
        return [
            'type' => ['required', Rule::in(['identity', 'certificate', 'other'])],
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
        ];
    }

    public static function category(): array
    {
        return [
            'name_en' => ['required', 'string', 'max:160'],
            'name_ne' => ['nullable', 'string', 'max:160'],
            'name_hi' => ['nullable', 'string', 'max:160'],
            'description_en' => ['nullable', 'string', 'max:3000'],
            'description_ne' => ['nullable', 'string', 'max:3000'],
            'description_hi' => ['nullable', 'string', 'max:3000'],
            'icon' => ['nullable', 'string', 'max:60'],
            'commission_percent_bps' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public static function course(bool $partial = false): array
    {
        $required = $partial ? 'nullable' : 'required';

        return [
            'category_id' => [$required, 'integer', 'exists:course_categories,id'],
            'title_en' => [$required, 'string', 'max:200'],
            'title_ne' => ['nullable', 'string', 'max:200'],
            'title_hi' => ['nullable', 'string', 'max:200'],
            'subtitle_en' => ['nullable', 'string', 'max:300'],
            'subtitle_ne' => ['nullable', 'string', 'max:300'],
            'subtitle_hi' => ['nullable', 'string', 'max:300'],
            'description_en' => ['nullable', 'string', 'max:20000'],
            'description_ne' => ['nullable', 'string', 'max:20000'],
            'description_hi' => ['nullable', 'string', 'max:20000'],
            'outcomes_en' => ['nullable', 'string', 'max:10000'],
            'outcomes_ne' => ['nullable', 'string', 'max:10000'],
            'outcomes_hi' => ['nullable', 'string', 'max:10000'],
            'requirements_en' => ['nullable', 'string', 'max:10000'],
            'requirements_ne' => ['nullable', 'string', 'max:10000'],
            'requirements_hi' => ['nullable', 'string', 'max:10000'],
            'trailer_type' => ['nullable', Rule::in(['none', 'upload', 'external'])],
            'trailer_url' => ['nullable', 'string', 'max:1000'],
            'difficulty' => ['nullable', Rule::in(['beginner', 'intermediate', 'advanced', 'all_levels'])],
            'language' => ['nullable', Rule::in(['en', 'ne', 'hi'])],
            'price_paisa' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'compare_price_paisa' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'certificate_enabled' => ['nullable', 'boolean'],
            'certificate_min_progress_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'certificate_requires_quiz_pass' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ];
    }

    public static function section(bool $partial = false): array
    {
        return [
            'title_en' => [$partial ? 'nullable' : 'required', 'string', 'max:200'],
            'title_ne' => ['nullable', 'string', 'max:200'],
            'title_hi' => ['nullable', 'string', 'max:200'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ];
    }

    public static function lesson(bool $partial = false): array
    {
        $required = $partial ? 'nullable' : 'required';

        return [
            'section_id' => [$required, 'integer'],
            'title_en' => [$required, 'string', 'max:200'],
            'title_ne' => ['nullable', 'string', 'max:200'],
            'title_hi' => ['nullable', 'string', 'max:200'],
            'type' => [$required, Rule::in(['video_upload', 'video_external', 'pdf', 'text', 'assignment', 'quiz'])],
            'is_preview' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'duration_seconds' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'content_en' => ['nullable', 'string', 'max:100000'],
            'content_ne' => ['nullable', 'string', 'max:100000'],
            'content_hi' => ['nullable', 'string', 'max:100000'],
            'external_url' => ['nullable', 'string', 'max:1000'],
            'assignment_max_score' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'file' => ['nullable', 'file', 'max:204800'], // 200 MB; mime checked per type in controller
            'quiz' => ['nullable', 'array'],
            'quiz.pass_percent' => ['nullable', 'integer', 'min:1', 'max:100'],
            'quiz.max_attempts' => ['nullable', 'integer', 'min:1', 'max:100'],
            'quiz.show_answers_after_submit' => ['nullable', 'boolean'],
            'quiz.questions' => ['nullable', 'array', 'max:100'],
            'quiz.questions.*.question_en' => ['required', 'string', 'max:2000'],
            'quiz.questions.*.question_ne' => ['nullable', 'string', 'max:2000'],
            'quiz.questions.*.question_hi' => ['nullable', 'string', 'max:2000'],
            'quiz.questions.*.type' => ['nullable', Rule::in(['single', 'multiple', 'true_false'])],
            'quiz.questions.*.points' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'quiz.questions.*.explanation_en' => ['nullable', 'string', 'max:5000'],
            'quiz.questions.*.explanation_ne' => ['nullable', 'string', 'max:5000'],
            'quiz.questions.*.explanation_hi' => ['nullable', 'string', 'max:5000'],
            'quiz.questions.*.options' => ['required', 'array', 'min:2', 'max:10'],
            'quiz.questions.*.options.*.text_en' => ['required', 'string', 'max:1000'],
            'quiz.questions.*.options.*.text_ne' => ['nullable', 'string', 'max:1000'],
            'quiz.questions.*.options.*.text_hi' => ['nullable', 'string', 'max:1000'],
            'quiz.questions.*.options.*.is_correct' => ['nullable', 'boolean'],
        ];
    }

    public static function review(): array
    {
        return [
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'title' => ['nullable', 'string', 'max:200'],
            'body' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public static function assignment(): array
    {
        return [
            'content' => ['nullable', 'string', 'max:20000'],
            'file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf,doc,docx,txt,zip', 'max:20480'],
        ];
    }

    public static function grade(): array
    {
        return [
            'status' => ['nullable', Rule::in(['graded', 'needs_resubmission'])],
            'score' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'feedback' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
