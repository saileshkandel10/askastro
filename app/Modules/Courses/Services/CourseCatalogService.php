<?php

namespace App\Modules\Courses\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Courses\Exceptions\CourseException;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseCategory;
use App\Modules\Courses\Models\CourseInstructor;
use App\Modules\Courses\Models\CourseLesson;
use App\Modules\Courses\Models\CourseQuiz;
use App\Modules\Courses\Models\CourseReviewEvent;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Notifications\CourseNotification;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Course catalog + instructor course building + admin review workflow.
 *
 * Review workflow: draft -> submitted -> under_review ->
 * changes_requested | approved | rejected; approved -> published
 * (instructor); published <-> unpublished (instructor).
 *
 * Re-review policy (documented in docs/PHASE_9.md): editing course
 * content or curriculum while `published` moves the course back to
 * `submitted` (it leaves the public catalog until re-approved and
 * re-published; already-enrolled students keep access). Editing while
 * `approved`/`unpublished` returns it to `draft`. Edits are refused
 * while `submitted`/`under_review`.
 */
class CourseCatalogService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly SettingsService $settings,
    ) {}

    public function enabled(): bool
    {
        return (bool) $this->settings->get('courses.enabled', true);
    }

    // ---- Public discovery ---------------------------------------------------

    public function discover(array $filters, int $perPage = 12): LengthAwarePaginator
    {
        $query = Course::query()->published()
            ->with(['category', 'instructor'])
            ->withCount(['lessons', 'enrollments' => fn ($q) => $q->whereIn('status', ['active', 'completed'])])
            ->withAvg(['reviews as rating_avg' => fn ($q) => $q->where('status', 'published')], 'rating')
            ->withCount(['reviews as reviews_count' => fn ($q) => $q->where('status', 'published')]);

        if (! empty($filters['search'])) {
            $term = '%'.$filters['search'].'%';
            $query->where(fn ($q) => $q->where('title_en', 'like', $term)
                ->orWhere('title_ne', 'like', $term)
                ->orWhere('title_hi', 'like', $term)
                ->orWhere('description_en', 'like', $term));
        }
        if (! empty($filters['category'])) {
            $query->whereHas('category', fn ($q) => $q->where('slug', $filters['category']));
        }
        if (! empty($filters['instructor'])) {
            $query->whereHas('instructor', fn ($q) => $q->where('slug', $filters['instructor']));
        }
        if (! empty($filters['difficulty'])) {
            $query->where('difficulty', $filters['difficulty']);
        }
        if (! empty($filters['language'])) {
            $query->where('language', $filters['language']);
        }
        if (isset($filters['free']) && $filters['free'] !== '' && $filters['free'] !== null) {
            filter_var($filters['free'], FILTER_VALIDATE_BOOLEAN)
                ? $query->where('price_paisa', 0)
                : $query->where('price_paisa', '>', 0);
        }
        if (isset($filters['max_price_paisa']) && $filters['max_price_paisa'] !== '') {
            $query->where('price_paisa', '<=', (int) $filters['max_price_paisa']);
        }
        match ($filters['sort'] ?? '') {
            'price_asc' => $query->orderBy('price_paisa'),
            'price_desc' => $query->orderByDesc('price_paisa'),
            'name' => $query->orderBy('title_en'),
            'rating' => $query->orderByDesc('rating_avg'),
            'newest' => $query->latest('published_at'),
            default => $query->orderBy('sort_order')->latest('published_at'),
        };

        return $query->paginate($perPage)->withQueryString();
    }

    public function publicCourse(string $slug): Course
    {
        $course = Course::query()->published()->where('slug', $slug)
            ->with(['category', 'instructor', 'sections.lessons', 'reviews' => fn ($q) => $q->where('status', 'published')->with('user')->latest('id')->limit(50)])
            ->withCount(['lessons', 'enrollments' => fn ($q) => $q->whereIn('status', ['active', 'completed'])])
            ->withAvg(['reviews as rating_avg' => fn ($q) => $q->where('status', 'published')], 'rating')
            ->withCount(['reviews as reviews_count' => fn ($q) => $q->where('status', 'published')])
            ->first();
        if (! $course) {
            throw new CourseException('courses_not_found', __('app.courses.errors.not_found'), 404);
        }

        return $course;
    }

    // ---- Categories (admin) ---------------------------------------------------

    public function storeCategory(User $admin, array $data): CourseCategory
    {
        $category = CourseCategory::create([
            'slug' => $this->uniqueCategorySlug($data['name_en']),
            'name_en' => $data['name_en'], 'name_ne' => $data['name_ne'] ?? null, 'name_hi' => $data['name_hi'] ?? null,
            'description_en' => $data['description_en'] ?? null, 'description_ne' => $data['description_ne'] ?? null,
            'description_hi' => $data['description_hi'] ?? null, 'icon' => $data['icon'] ?? null,
            'commission_percent_bps' => $data['commission_percent_bps'] ?? null,
            'sort_order' => $data['sort_order'] ?? 0, 'is_active' => $data['is_active'] ?? true,
        ]);
        $this->audit->log('courses.category_created', $category, actor: $admin);

        return $category;
    }

    public function updateCategory(User $admin, CourseCategory $category, array $data): CourseCategory
    {
        $category->update(array_intersect_key($data, array_flip([
            'name_en', 'name_ne', 'name_hi', 'description_en', 'description_ne', 'description_hi',
            'icon', 'commission_percent_bps', 'sort_order', 'is_active',
        ])));
        $this->audit->log('courses.category_updated', $category, actor: $admin);

        return $category->fresh();
    }

    public function deleteCategory(User $admin, CourseCategory $category): void
    {
        if ($category->courses()->exists()) {
            // Never orphan courses: deactivate instead of deleting.
            $category->update(['is_active' => false]);
            $this->audit->log('courses.category_deactivated', $category, actor: $admin);

            return;
        }
        $this->audit->log('courses.category_deleted', $category, actor: $admin);
        $category->delete();
    }

    // ---- Instructor course building -------------------------------------------

    public function createCourse(CourseInstructor $instructor, array $data): Course
    {
        $course = Course::create($this->courseAttributes($data) + [
            'instructor_id' => $instructor->id,
            'slug' => $this->uniqueCourseSlug($data['title_en']),
            'status' => 'draft',
        ]);
        $this->event($course, $instructor->user, null, 'draft', 'created');

        return $this->loadCourse($course);
    }

    public function updateCourse(CourseInstructor $instructor, Course $course, array $data): Course
    {
        $this->assertOwns($instructor, $course);
        $this->assertEditable($course);
        $course->update($this->courseAttributes($data, partial: true));
        $this->applyEditPolicy($course, $instructor->user);

        return $this->loadCourse($course->fresh());
    }

    public function uploadThumbnail(CourseInstructor $instructor, Course $course, UploadedFile $file): Course
    {
        $this->assertOwns($instructor, $course);
        $this->assertEditable($course);
        if ($course->thumbnail_path) {
            Storage::disk($course->thumbnail_disk ?: 'public')->delete($course->thumbnail_path);
        }
        $course->update([
            'thumbnail_disk' => 'public',
            'thumbnail_path' => $file->store('courses/thumbnails/'.$course->id, 'public'),
        ]);

        return $this->loadCourse($course->fresh());
    }

    public function uploadTrailer(CourseInstructor $instructor, Course $course, UploadedFile $file): Course
    {
        $this->assertOwns($instructor, $course);
        $this->assertEditable($course);
        if ($course->trailer_path) {
            Storage::disk($course->trailer_disk ?: 'public')->delete($course->trailer_path);
        }
        $course->update([
            'trailer_type' => 'upload', 'trailer_disk' => 'public', 'trailer_url' => null,
            'trailer_path' => $file->store('courses/trailers/'.$course->id, 'public'),
        ]);

        return $this->loadCourse($course->fresh());
    }

    public function storeSection(CourseInstructor $instructor, Course $course, array $data): CourseSection
    {
        $this->assertOwns($instructor, $course);
        $this->assertEditable($course);
        $section = $course->sections()->create([
            'title_en' => $data['title_en'], 'title_ne' => $data['title_ne'] ?? null, 'title_hi' => $data['title_hi'] ?? null,
            'sort_order' => $data['sort_order'] ?? ((int) $course->sections()->max('sort_order') + 10),
        ]);
        $this->applyEditPolicy($course, $instructor->user);

        return $section;
    }

    public function updateSection(CourseInstructor $instructor, CourseSection $section, array $data): CourseSection
    {
        $course = $section->course;
        $this->assertOwns($instructor, $course);
        $this->assertEditable($course);
        $section->update(array_intersect_key($data, array_flip(['title_en', 'title_ne', 'title_hi', 'sort_order'])));
        $this->applyEditPolicy($course, $instructor->user);

        return $section->fresh();
    }

    public function deleteSection(CourseInstructor $instructor, CourseSection $section): void
    {
        $course = $section->course;
        $this->assertOwns($instructor, $course);
        $this->assertEditable($course);
        foreach ($section->lessons as $lesson) {
            $this->deleteLessonFile($lesson);
        }
        $section->delete();
        $this->applyEditPolicy($course, $instructor->user);
    }

    public function storeLesson(CourseInstructor $instructor, Course $course, array $data, ?UploadedFile $file = null): CourseLesson
    {
        $this->assertOwns($instructor, $course);
        $this->assertEditable($course);
        $section = $course->sections()->find($data['section_id']);
        if (! $section) {
            throw new CourseException('courses_section_not_found', __('app.courses.errors.not_found'), 404);
        }

        $attributes = $this->lessonAttributes($data);
        $lesson = DB::transaction(function () use ($course, $section, $attributes, $data, $file) {
            $lesson = $section->lessons()->create($attributes + ['course_id' => $course->id]);
            if ($file && in_array($lesson->type, ['video_upload', 'pdf'], true)) {
                $this->storeLessonFile($lesson, $file);
            }
            if ($lesson->type === 'quiz') {
                $this->syncQuiz($lesson, $data['quiz'] ?? []);
            }

            return $lesson;
        });
        $this->applyEditPolicy($course, $instructor->user);

        return $lesson->fresh(['quiz.questions.options']);
    }

    public function updateLesson(CourseInstructor $instructor, CourseLesson $lesson, array $data, ?UploadedFile $file = null): CourseLesson
    {
        $course = $lesson->course;
        $this->assertOwns($instructor, $course);
        $this->assertEditable($course);
        if (isset($data['section_id']) && ! $course->sections()->whereKey($data['section_id'])->exists()) {
            throw new CourseException('courses_section_not_found', __('app.courses.errors.not_found'), 404);
        }

        DB::transaction(function () use ($lesson, $data, $file) {
            $lesson->update($this->lessonAttributes($data, partial: true));
            if ($file && in_array($lesson->type, ['video_upload', 'pdf'], true)) {
                $this->deleteLessonFile($lesson);
                $this->storeLessonFile($lesson->fresh(), $file);
            }
            if ($lesson->type === 'quiz' && isset($data['quiz'])) {
                $this->syncQuiz($lesson->fresh(), $data['quiz']);
            }
        });
        $this->applyEditPolicy($course, $instructor->user);

        return $lesson->fresh(['quiz.questions.options']);
    }

    public function deleteLesson(CourseInstructor $instructor, CourseLesson $lesson): void
    {
        $course = $lesson->course;
        $this->assertOwns($instructor, $course);
        $this->assertEditable($course);
        $this->deleteLessonFile($lesson);
        $lesson->delete();
        $this->applyEditPolicy($course, $instructor->user);
    }

    // ---- Workflow transitions ---------------------------------------------------

    /** Instructor actions: submit|publish|unpublish. */
    public function instructorTransition(CourseInstructor $instructor, Course $course, string $action): Course
    {
        $this->assertOwns($instructor, $course);
        $allowed = [
            'submit' => ['draft', 'changes_requested', 'rejected'],
            'publish' => ['approved', 'unpublished'],
            'unpublish' => ['published'],
        ];
        if (! isset($allowed[$action]) || ! in_array($course->status, $allowed[$action], true)) {
            throw new CourseException('courses_invalid_transition', __('app.courses.errors.invalid_transition'));
        }
        if ($action === 'submit') {
            $this->assertReadyForReview($course);
        }

        $from = $course->status;
        $to = match ($action) {
            'submit' => 'submitted',
            'publish' => 'published',
            'unpublish' => 'unpublished',
        };
        $course->update([
            'status' => $to,
            'submitted_at' => $action === 'submit' ? now() : $course->submitted_at,
            'published_at' => $action === 'publish' ? now() : $course->published_at,
            'moderation_reason' => $action === 'submit' ? null : $course->moderation_reason,
        ]);
        $this->event($course, $instructor->user, $from, $to, $action);
        $this->audit->log('courses.course_'.$action, $course, ['from' => $from, 'to' => $to], actor: $instructor->user);
        if ($action === 'submit') {
            User::query()->whereHas('roles', fn ($q) => $q->whereIn('slug', ['super_admin', 'admin']))
                ->each(fn (User $admin) => $admin->notify(new CourseNotification('course_submitted', [
                    'reference' => $course->slug, 'course' => $course->title_en,
                ], '/admin/courses')));
        }

        return $this->loadCourse($course->fresh());
    }

    /** Admin review: start_review|approve|changes_requested|reject|unpublish. */
    public function adminReview(User $admin, Course $course, string $action, ?string $reason = null): Course
    {
        $allowed = [
            'start_review' => ['submitted'],
            'approve' => ['submitted', 'under_review'],
            'changes_requested' => ['submitted', 'under_review'],
            'reject' => ['submitted', 'under_review'],
            'unpublish' => ['published'],
        ];
        if (! isset($allowed[$action]) || ! in_array($course->status, $allowed[$action], true)) {
            throw new CourseException('courses_invalid_transition', __('app.courses.errors.invalid_transition'));
        }
        if (in_array($action, ['changes_requested', 'reject'], true) && ! $reason) {
            throw new CourseException('courses_reason_required', __('app.courses.errors.reason_required'));
        }

        $from = $course->status;
        $to = match ($action) {
            'start_review' => 'under_review',
            'approve' => 'approved',
            'changes_requested' => 'changes_requested',
            'reject' => 'rejected',
            'unpublish' => 'unpublished',
        };
        $course->update([
            'status' => $to, 'reviewed_by' => $admin->id, 'reviewed_at' => now(),
            'moderation_reason' => $reason,
        ]);
        $this->event($course, $admin, $from, $to, $reason);
        $this->audit->log('courses.course_'.$action, $course, ['from' => $from, 'to' => $to, 'reason' => $reason], actor: $admin);
        $course->instructor?->user?->notify(new CourseNotification('course_'.$action, [
            'reference' => $course->slug, 'course' => $course->title_en, 'reason' => $reason ?? '',
        ], '/courses/instructor'));

        return $this->loadCourse($course->fresh());
    }

    // ---- Helpers ------------------------------------------------------------------

    public function loadCourse(Course $course): Course
    {
        return $course->load(['category', 'instructor', 'sections.lessons.quiz.questions.options', 'events.actor'])
            ->loadCount(['lessons', 'enrollments' => fn ($q) => $q->whereIn('status', ['active', 'completed'])]);
    }

    public function assertOwns(CourseInstructor $instructor, Course $course): void
    {
        if ($course->instructor_id !== $instructor->id) {
            throw new CourseException('courses_forbidden', __('app.courses.errors.forbidden'), 403);
        }
    }

    private function assertEditable(Course $course): void
    {
        if (in_array($course->status, ['submitted', 'under_review'], true)) {
            throw new CourseException('courses_course_locked', __('app.courses.errors.course_locked'));
        }
    }

    /** Published edits re-enter review; approved/unpublished edits return to draft. */
    private function applyEditPolicy(Course $course, ?User $actor): void
    {
        $course->refresh();
        $to = match ($course->status) {
            'published' => 'submitted',
            'approved', 'unpublished' => 'draft',
            default => null,
        };
        if ($to === null) {
            return;
        }
        $from = $course->status;
        $course->update([
            'status' => $to,
            'submitted_at' => $to === 'submitted' ? now() : $course->submitted_at,
            'moderation_reason' => null,
        ]);
        $this->event($course, $actor, $from, $to, 'edit_re_review');
        $this->audit->log('courses.course_edit_re_review', $course, ['from' => $from, 'to' => $to], actor: $actor);
    }

    private function assertReadyForReview(Course $course): void
    {
        $missing = [];
        if (! $course->description_en) {
            $missing[] = 'description_en';
        }
        if (! $course->sections()->exists()) {
            $missing[] = 'sections';
        }
        if (! $course->lessons()->exists()) {
            $missing[] = 'lessons';
        }
        foreach ($course->lessons()->with('quiz.questions.options')->get() as $lesson) {
            if ($lesson->type === 'video_upload' && ! $lesson->file_path) {
                $missing[] = 'lesson_video:'.$lesson->id;
            }
            if ($lesson->type === 'pdf' && ! $lesson->file_path) {
                $missing[] = 'lesson_pdf:'.$lesson->id;
            }
            if ($lesson->type === 'video_external' && ! $lesson->external_id) {
                $missing[] = 'lesson_external:'.$lesson->id;
            }
            if ($lesson->type === 'quiz') {
                $quiz = $lesson->quiz;
                if (! $quiz || $quiz->questions->isEmpty()) {
                    $missing[] = 'quiz_questions:'.$lesson->id;
                } else {
                    foreach ($quiz->questions as $question) {
                        if ($question->options->count() < 2 || ! $question->options->contains('is_correct', true)) {
                            $missing[] = 'quiz_options:'.$question->id;
                        }
                    }
                }
            }
        }
        if ($missing !== []) {
            throw new CourseException('courses_course_incomplete', __('app.courses.errors.course_incomplete').' '.implode(', ', $missing));
        }
    }

    private function courseAttributes(array $data, bool $partial = false): array
    {
        $fields = [
            'category_id', 'title_en', 'title_ne', 'title_hi', 'subtitle_en', 'subtitle_ne', 'subtitle_hi',
            'description_en', 'description_ne', 'description_hi', 'outcomes_en', 'outcomes_ne', 'outcomes_hi',
            'requirements_en', 'requirements_ne', 'requirements_hi', 'difficulty', 'language',
            'price_paisa', 'compare_price_paisa', 'certificate_enabled',
            'certificate_min_progress_percent', 'certificate_requires_quiz_pass', 'sort_order',
        ];
        $attributes = array_intersect_key($data, array_flip($fields));
        if (! $partial) {
            $attributes += [
                'difficulty' => 'beginner', 'language' => 'en', 'price_paisa' => 0,
                'certificate_enabled' => true, 'certificate_min_progress_percent' => 100,
                'certificate_requires_quiz_pass' => true, 'sort_order' => 0,
            ];
        }
        if (array_key_exists('trailer_url', $data)) {
            if (! empty($data['trailer_url'])) {
                $parsed = self::parseExternalVideoUrl((string) $data['trailer_url']);
                if ($parsed === null) {
                    throw new CourseException('courses_external_url_invalid', __('app.courses.errors.external_url_invalid'));
                }
                $attributes['trailer_type'] = 'external';
                $attributes['trailer_url'] = (string) $data['trailer_url'];
            } elseif (($data['trailer_type'] ?? null) === 'none') {
                $attributes['trailer_type'] = 'none';
                $attributes['trailer_url'] = null;
            }
        }

        return $attributes;
    }

    private function lessonAttributes(array $data, bool $partial = false): array
    {
        $fields = [
            'section_id', 'title_en', 'title_ne', 'title_hi', 'type', 'is_preview', 'sort_order',
            'duration_seconds', 'content_en', 'content_ne', 'content_hi', 'assignment_max_score',
        ];
        $attributes = array_intersect_key($data, array_flip($fields));
        if (! $partial) {
            $attributes += ['is_preview' => false, 'sort_order' => 0, 'assignment_max_score' => 100];
        }
        $type = $attributes['type'] ?? null;
        if (array_key_exists('external_url', $data)) {
            if (! empty($data['external_url'])) {
                $parsed = self::parseExternalVideoUrl((string) $data['external_url']);
                if ($parsed === null) {
                    throw new CourseException('courses_external_url_invalid', __('app.courses.errors.external_url_invalid'));
                }
                $attributes['external_url'] = (string) $data['external_url'];
                $attributes['external_provider'] = $parsed['provider'];
                $attributes['external_id'] = $parsed['id'];
            } else {
                $attributes['external_url'] = null;
                $attributes['external_provider'] = null;
                $attributes['external_id'] = null;
            }
        }
        if ($type === 'video_external' && empty($attributes['external_id']) && empty($data['external_url'])) {
            // Keep existing external reference on partial updates; creation
            // without a URL is caught at submit-for-review time.
            if (! $partial) {
                throw new CourseException('courses_external_url_invalid', __('app.courses.errors.external_url_invalid'));
            }
        }

        return $attributes;
    }

    private function storeLessonFile(CourseLesson $lesson, UploadedFile $file): void
    {
        $lesson->update([
            'file_disk' => 'local', // private disk
            'file_path' => $file->store('courses/lessons/'.$lesson->course_id, 'local'),
            'file_original_name' => $file->getClientOriginalName(),
            'file_mime' => $file->getClientMimeType(),
            'file_size_bytes' => $file->getSize(),
        ]);
    }

    private function deleteLessonFile(CourseLesson $lesson): void
    {
        if ($lesson->file_path) {
            Storage::disk($lesson->file_disk ?: 'local')->delete($lesson->file_path);
        }
    }

    /** Replace quiz definition (questions/options) atomically. */
    private function syncQuiz(CourseLesson $lesson, array $quizData): CourseQuiz
    {
        $quiz = CourseQuiz::query()->updateOrCreate(
            ['lesson_id' => $lesson->id],
            [
                'course_id' => $lesson->course_id,
                'pass_percent' => $quizData['pass_percent'] ?? 70,
                'max_attempts' => $quizData['max_attempts'] ?? null,
                'show_answers_after_submit' => $quizData['show_answers_after_submit'] ?? true,
            ],
        );
        if (isset($quizData['questions'])) {
            $quiz->questions()->delete(); // cascades options
            foreach (array_values($quizData['questions']) as $i => $questionData) {
                $question = $quiz->questions()->create([
                    'question_en' => $questionData['question_en'],
                    'question_ne' => $questionData['question_ne'] ?? null,
                    'question_hi' => $questionData['question_hi'] ?? null,
                    'type' => $questionData['type'] ?? 'single',
                    'points' => $questionData['points'] ?? 1,
                    'explanation_en' => $questionData['explanation_en'] ?? null,
                    'explanation_ne' => $questionData['explanation_ne'] ?? null,
                    'explanation_hi' => $questionData['explanation_hi'] ?? null,
                    'sort_order' => $questionData['sort_order'] ?? ($i + 1) * 10,
                ]);
                foreach (array_values($questionData['options'] ?? []) as $j => $optionData) {
                    $question->options()->create([
                        'text_en' => $optionData['text_en'],
                        'text_ne' => $optionData['text_ne'] ?? null,
                        'text_hi' => $optionData['text_hi'] ?? null,
                        'is_correct' => (bool) ($optionData['is_correct'] ?? false),
                        'sort_order' => $optionData['sort_order'] ?? ($j + 1) * 10,
                    ]);
                }
            }
        }

        return $quiz;
    }

    /**
     * Whitelist external video providers. Returns provider + video id or
     * null. External embeds are NOT access-controlled by ASK ASTRO: anyone
     * with the provider URL can watch; instructors must set provider-side
     * privacy (e.g. unlisted / domain-restricted) themselves.
     *
     * @return array{provider:string,id:string}|null
     */
    public static function parseExternalVideoUrl(string $url): ?array
    {
        $parts = parse_url(trim($url));
        if (! $parts || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            return null;
        }
        $host = strtolower($parts['host']);
        $path = $parts['path'] ?? '';
        parse_str($parts['query'] ?? '', $query);

        if (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com'], true)) {
            $id = $query['v'] ?? null;
            if (! $id && preg_match('#^/(?:embed|shorts|live)/([A-Za-z0-9_-]{6,20})$#', $path, $m)) {
                $id = $m[1];
            }

            return $id && preg_match('/^[A-Za-z0-9_-]{6,20}$/', (string) $id)
                ? ['provider' => 'youtube', 'id' => (string) $id] : null;
        }
        if ($host === 'youtu.be' && preg_match('#^/([A-Za-z0-9_-]{6,20})$#', $path, $m)) {
            return ['provider' => 'youtube', 'id' => $m[1]];
        }
        if (in_array($host, ['vimeo.com', 'www.vimeo.com'], true) && preg_match('#^/(\d{5,15})$#', $path, $m)) {
            return ['provider' => 'vimeo', 'id' => $m[1]];
        }
        if ($host === 'player.vimeo.com' && preg_match('#^/video/(\d{5,15})$#', $path, $m)) {
            return ['provider' => 'vimeo', 'id' => $m[1]];
        }

        return null;
    }

    public function event(Course $course, ?User $actor, ?string $from, string $to, ?string $note = null): void
    {
        CourseReviewEvent::create([
            'course_id' => $course->id, 'actor_id' => $actor?->id,
            'from_status' => $from, 'to_status' => $to, 'note' => $note, 'created_at' => now(),
        ]);
    }

    private function uniqueCourseSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'course';
        $slug = $base;
        $i = 1;
        while (Course::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.(++$i);
        }

        return $slug;
    }

    private function uniqueCategorySlug(string $name): string
    {
        $base = Str::slug($name) ?: 'category';
        $slug = $base;
        $i = 1;
        while (CourseCategory::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.(++$i);
        }

        return $slug;
    }
}
