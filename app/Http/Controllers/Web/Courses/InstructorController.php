<?php

namespace App\Http\Controllers\Web\Courses;

use App\Http\Controllers\Concerns\CourseResponses;
use App\Modules\Platform\Services\PublicDataCache;
use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Courses\Exceptions\CourseException;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseAssignmentSubmission;
use App\Modules\Courses\Models\CourseCategory;
use App\Modules\Courses\Models\CourseEnrollment;
use App\Modules\Courses\Models\CourseInstructorDocument;
use App\Modules\Courses\Models\CourseLesson;
use App\Modules\Courses\Models\CourseQuizAttempt;
use App\Modules\Courses\Models\CourseReview;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Services\CourseCatalogService;
use App\Modules\Courses\Services\CourseInstructorService;
use App\Modules\Courses\Services\CourseLearningService;
use App\Modules\Courses\Services\CoursePresenter;
use App\Modules\Courses\Services\CourseValidation;
use App\Modules\Finance\Models\AstrologerEarning;
use App\Modules\Finance\Models\AstrologerPayoutMethod;
use App\Modules\Finance\Models\WithdrawalRequest;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Finance\Services\WithdrawalService;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/** Instructor application + dashboard (courses, grading, earnings/payout). */
class InstructorController extends Controller
{
    use CourseResponses;

    public function __construct(
        private readonly CourseInstructorService $instructors,
        private readonly CourseCatalogService $catalog,
        private readonly CourseLearningService $learning,
        private readonly WalletService $wallets,
        private readonly WithdrawalService $withdrawals,
        private readonly SettingsService $settings,
        private readonly AuditLogger $audit,
    ) {}

    // ---- Application -----------------------------------------------------------

    public function apply(Request $request): Response
    {
        $instructor = $this->instructors->forUser($request->user())->load('documents');

        return Inertia::render('Courses/Instructor/Apply', [
            'instructor' => CoursePresenter::instructor($instructor, self: true),
            'terms_version' => (string) $this->settings->get('courses.terms_version', '1.0'),
            'terms_text' => (string) $this->settings->get('courses.terms_text', ''),
        ]);
    }

    public function updateApplication(Request $request)
    {
        $data = $request->validate(CourseValidation::instructorApplication());
        try {
            $instructor = $this->instructors->updateApplication($request->user(), $data);
        } catch (\Throwable $e) {
            return $this->courseFail($request, $e);
        }

        return $this->courseOk($request, ['instructor' => CoursePresenter::instructor($instructor, self: true)],
            '/courses/instructor/apply', __('app.courses.messages.application_saved'));
    }

    public function submitApplication(Request $request)
    {
        try {
            $instructor = $this->instructors->submit($request->user());
        } catch (\Throwable $e) {
            return $this->courseFail($request, $e);
        }

        return $this->courseOk($request, ['instructor' => CoursePresenter::instructor($instructor, self: true)],
            '/courses/instructor/apply', __('app.courses.messages.application_submitted'));
    }

    public function storeDocument(Request $request)
    {
        $data = $request->validate(CourseValidation::document());
        try {
            $document = $this->instructors->storeDocument($request->user(), $request->file('file'), $data['type']);
        } catch (\Throwable $e) {
            return $this->courseFail($request, $e);
        }

        return $this->courseOk($request, ['document' => ['id' => $document->id, 'type' => $document->type]],
            '/courses/instructor/apply', __('app.courses.messages.document_uploaded'), 201);
    }

    public function destroyDocument(Request $request, CourseInstructorDocument $document)
    {
        try {
            $this->instructors->deleteDocument($request->user(), $document);
        } catch (\Throwable $e) {
            return $this->courseFail($request, $e);
        }

        return $this->courseOk($request, [], '/courses/instructor/apply', __('app.courses.messages.document_deleted'));
    }

    public function downloadDocument(Request $request, CourseInstructorDocument $document)
    {
        $user = $request->user();
        $isOwner = $document->instructor?->user_id === $user->id;
        if (! $isOwner && ! $user->hasPermission('courses.instructors.view')) {
            abort(403);
        }
        if (! $isOwner) {
            $this->audit->log('courses.kyc_document_viewed', $document->instructor, ['document_id' => $document->id], actor: $user);
        }
        abort_unless(Storage::disk($document->disk)->exists($document->path), 404);

        return Storage::disk($document->disk)->download($document->path, $document->original_name ?: 'document');
    }

    // ---- Dashboard ---------------------------------------------------------------

    public function dashboard(Request $request): Response
    {
        $instructor = $this->instructors->approvedFor($request->user());
        $courses = $instructor->courses()->with(['category', 'instructor', 'sections.lessons.quiz.questions.options', 'events.actor'])
            ->withCount(['lessons', 'enrollments' => fn ($q) => $q->whereIn('status', ['active', 'completed'])])
            ->latest('id')->get();
        $courseIds = $courses->pluck('id');
        $enrollments = CourseEnrollment::query()->whereIn('course_id', $courseIds)
            ->with(['course', 'user'])->latest('id')->limit(100)->get();
        $submissions = CourseAssignmentSubmission::query()
            ->whereHas('lesson', fn ($q) => $q->whereIn('course_id', $courseIds))
            ->with(['lesson.course', 'user'])->latest('id')->limit(100)->get();
        $attempts = CourseQuizAttempt::query()
            ->whereHas('lesson', fn ($q) => $q->whereIn('course_id', $courseIds))
            ->latest('id')->limit(100)->get();
        $reviews = CourseReview::query()->whereIn('course_id', $courseIds)
            ->with(['user', 'course'])->latest('id')->limit(50)->get();
        $wallet = $this->wallets->earningsWallet($request->user());
        $earnings = AstrologerEarning::query()->where('wallet_id', $wallet->id)
            ->where('service', 'courses')->latest('id')->limit(50)->get();

        return Inertia::render('Courses/Instructor/Dashboard', [
            'instructor' => CoursePresenter::instructor($instructor->load('documents'), self: true),
            'courses' => $courses->map(fn ($c) => CoursePresenter::course($c, ['manage' => true]))->all(),
            'categories' => PublicDataCache::courseCategories()
                ->map(fn ($c) => CoursePresenter::category($c))->all(),
            'enrollments' => $enrollments->map(fn ($e) => CoursePresenter::enrollment($e, admin: true))->all(),
            'submissions' => $submissions->map(fn ($s) => CoursePresenter::submission($s, manage: true))->all(),
            'attempts' => $attempts->map(fn ($a) => CoursePresenter::attempt($a))->all(),
            'reviews' => $reviews->map(fn ($r) => CoursePresenter::review($r) + ['course_title' => $r->course?->localizedTitle()])->all(),
            'wallet' => [
                'pending_paisa' => $wallet->pending_paisa,
                'available_paisa' => $wallet->available_paisa,
                'reserved_paisa' => $wallet->reserved_paisa,
            ],
            'earnings' => $earnings->map(fn ($e) => [
                'id' => $e->id, 'gross_paisa' => $e->gross_paisa, 'commission_paisa' => $e->commission_paisa,
                'net_paisa' => $e->net_paisa, 'status' => $e->status,
                'available_at' => $e->available_at?->toIso8601String(),
                'reference' => $e->metadata['course_slug'] ?? null,
                'created_at' => $e->created_at?->toIso8601String(),
            ])->all(),
            'payout_methods' => AstrologerPayoutMethod::query()->where('user_id', $request->user()->id)->where('is_active', true)->get()
                ->map(fn ($m) => ['id' => $m->id, 'type' => $m->type, 'account_name' => $m->account_name, 'masked_account' => $m->maskedAccount(), 'is_default' => $m->is_default])->all(),
            'withdrawals' => WithdrawalRequest::query()->where('user_id', $request->user()->id)->latest('id')->limit(20)->get()
                ->map(fn ($w) => ['uuid' => $w->uuid, 'amount_paisa' => $w->amount_paisa, 'status' => $w->status, 'created_at' => $w->created_at?->toIso8601String()])->all(),
            'min_withdrawal_paisa' => (int) $this->settings->get('finance.min_withdrawal_paisa', 50000),
            'stats' => [
                'courses' => $courses->count(),
                'published' => $courses->where('status', 'published')->count(),
                'enrollments' => $enrollments->whereIn('status', ['active', 'completed'])->count(),
                'completed' => $enrollments->where('status', 'completed')->count(),
                'pending_grading' => $submissions->where('status', 'submitted')->count(),
                'quiz_pass_rate' => $attempts->count() ? (int) round($attempts->where('passed', true)->count() * 100 / $attempts->count()) : null,
            ],
        ]);
    }

    // ---- Course building -----------------------------------------------------------

    public function storeCourse(Request $request)
    {
        $data = $request->validate(CourseValidation::course());
        try {
            $instructor = $this->instructors->approvedFor($request->user());
            $course = $this->catalog->createCourse($instructor, $data);
        } catch (\Throwable $e) {
            return $this->courseFail($request, $e);
        }

        return $this->courseOk($request, ['course' => CoursePresenter::course($course, ['manage' => true])],
            '/courses/instructor', __('app.courses.messages.course_saved'), 201);
    }

    public function updateCourse(Request $request, Course $course)
    {
        $data = $request->validate(CourseValidation::course(partial: true));
        try {
            $instructor = $this->instructors->approvedFor($request->user());
            $course = $this->catalog->updateCourse($instructor, $course, $data);
        } catch (\Throwable $e) {
            return $this->courseFail($request, $e);
        }

        return $this->courseOk($request, ['course' => CoursePresenter::course($course, ['manage' => true])],
            '/courses/instructor', __('app.courses.messages.course_saved'));
    }

    public function uploadThumbnail(Request $request, Course $course)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);
        try {
            $instructor = $this->instructors->approvedFor($request->user());
            $course = $this->catalog->uploadThumbnail($instructor, $course, $request->file('file'));
        } catch (\Throwable $e) {
            return $this->courseFail($request, $e);
        }

        return $this->courseOk($request, ['course' => CoursePresenter::course($course, ['manage' => true])],
            '/courses/instructor', __('app.courses.messages.course_saved'));
    }

    public function uploadTrailer(Request $request, Course $course)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:mp4,webm,mov', 'max:102400']]);
        try {
            $instructor = $this->instructors->approvedFor($request->user());
            $course = $this->catalog->uploadTrailer($instructor, $course, $request->file('file'));
        } catch (\Throwable $e) {
            return $this->courseFail($request, $e);
        }

        return $this->courseOk($request, ['course' => CoursePresenter::course($course, ['manage' => true])],
            '/courses/instructor', __('app.courses.messages.course_saved'));
    }

    public function transitionCourse(Request $request, Course $course)
    {
        $data = $request->validate(['action' => ['required', 'in:submit,publish,unpublish']]);
        try {
            $instructor = $this->instructors->approvedFor($request->user());
            $course = $this->catalog->instructorTransition($instructor, $course, $data['action']);
        } catch (\Throwable $e) {
            return $this->courseFail($request, $e);
        }

        return $this->courseOk($request, ['course' => CoursePresenter::course($course, ['manage' => true])],
            '/courses/instructor', __('app.courses.messages.course_transitioned'));
    }

    public function storeSection(Request $request, Course $course)
    {
        $data = $request->validate(CourseValidation::section());
        try {
            $instructor = $this->instructors->approvedFor($request->user());
            $section = $this->catalog->storeSection($instructor, $course, $data);
        } catch (\Throwable $e) {
            return $this->courseFail($request, $e);
        }

        return $this->courseOk($request, ['section' => CoursePresenter::section($section, ['manage' => true])],
            '/courses/instructor', __('app.courses.messages.section_saved'), 201);
    }

    public function updateSection(Request $request, CourseSection $section)
    {
        $data = $request->validate(CourseValidation::section(partial: true));
        try {
            $instructor = $this->instructors->approvedFor($request->user());
            $section = $this->catalog->updateSection($instructor, $section, $data);
        } catch (\Throwable $e) {
            return $this->courseFail($request, $e);
        }

        return $this->courseOk($request, ['section' => CoursePresenter::section($section, ['manage' => true])],
            '/courses/instructor', __('app.courses.messages.section_saved'));
    }

    public function destroySection(Request $request, CourseSection $section)
    {
        try {
            $instructor = $this->instructors->approvedFor($request->user());
            $this->catalog->deleteSection($instructor, $section);
        } catch (\Throwable $e) {
            return $this->courseFail($request, $e);
        }

        return $this->courseOk($request, [], '/courses/instructor', __('app.courses.messages.section_deleted'));
    }

    public function storeLesson(Request $request, Course $course)
    {
        $data = $request->validate(CourseValidation::lesson());
        try {
            $this->assertLessonFile($request, $data['type']);
            $instructor = $this->instructors->approvedFor($request->user());
            $lesson = $this->catalog->storeLesson($instructor, $course, $data, $request->file('file'));
        } catch (\Throwable $e) {
            return $this->courseFail($request, $e);
        }

        return $this->courseOk($request, ['lesson' => CoursePresenter::lesson($lesson, ['manage' => true])],
            '/courses/instructor', __('app.courses.messages.lesson_saved'), 201);
    }

    public function updateLesson(Request $request, CourseLesson $lesson)
    {
        $data = $request->validate(CourseValidation::lesson(partial: true));
        try {
            $this->assertLessonFile($request, $data['type'] ?? $lesson->type);
            $instructor = $this->instructors->approvedFor($request->user());
            $lesson = $this->catalog->updateLesson($instructor, $lesson, $data, $request->file('file'));
        } catch (\Throwable $e) {
            return $this->courseFail($request, $e);
        }

        return $this->courseOk($request, ['lesson' => CoursePresenter::lesson($lesson, ['manage' => true])],
            '/courses/instructor', __('app.courses.messages.lesson_saved'));
    }

    public function destroyLesson(Request $request, CourseLesson $lesson)
    {
        try {
            $instructor = $this->instructors->approvedFor($request->user());
            $this->catalog->deleteLesson($instructor, $lesson);
        } catch (\Throwable $e) {
            return $this->courseFail($request, $e);
        }

        return $this->courseOk($request, [], '/courses/instructor', __('app.courses.messages.lesson_deleted'));
    }

    public function gradeSubmission(Request $request, string $uuid)
    {
        $data = $request->validate(CourseValidation::grade());
        try {
            $instructor = $this->instructors->approvedFor($request->user());
            $submission = CourseAssignmentSubmission::query()->where('uuid', $uuid)
                ->with(['lesson.course.instructor', 'enrollment', 'user'])
                ->firstOr(fn () => throw new CourseException('courses_not_found', __('app.courses.errors.not_found'), 404));
            $submission = $this->learning->gradeAssignment($instructor, $submission, $data);
        } catch (\Throwable $e) {
            return $this->courseFail($request, $e);
        }

        return $this->courseOk($request, ['submission' => CoursePresenter::submission($submission, manage: true)],
            '/courses/instructor', __('app.courses.messages.assignment_graded'));
    }

    public function downloadSubmissionFile(Request $request, string $uuid)
    {
        $instructor = $this->instructors->approvedFor($request->user());
        $submission = CourseAssignmentSubmission::query()->where('uuid', $uuid)
            ->with('lesson.course')->firstOrFail();
        if ($submission->lesson->course->instructor_id !== $instructor->id) {
            abort(403);
        }
        abort_unless($submission->file_path && Storage::disk($submission->file_disk ?: 'local')->exists($submission->file_path), 404);

        return Storage::disk($submission->file_disk ?: 'local')->download($submission->file_path, $submission->file_original_name ?: 'submission');
    }

    // ---- Payout (Finance reuse) -------------------------------------------------------

    public function storePayoutMethod(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', 'in:bank,esewa,khalti,fonepay'],
            'account_name' => ['required', 'string', 'max:128'],
            'account_number' => ['required', 'string', 'max:64'],
            'bank_name' => ['nullable', 'string', 'max:128'],
            'branch' => ['nullable', 'string', 'max:128'],
            'is_default' => ['nullable', 'boolean'],
        ]);
        try {
            $this->instructors->approvedFor($request->user());
            if (! empty($data['is_default'])) {
                AstrologerPayoutMethod::query()->where('user_id', $request->user()->id)->update(['is_default' => false]);
            }
            $method = AstrologerPayoutMethod::create(array_merge($data, ['user_id' => $request->user()->id, 'is_active' => true]));
        } catch (\Throwable $e) {
            return $this->courseFail($request, $e);
        }

        return $this->courseOk($request, ['payout_method' => ['id' => $method->id, 'type' => $method->type, 'masked_account' => $method->maskedAccount()]],
            '/courses/instructor', __('app.courses.messages.settings_saved'), 201);
    }

    public function withdraw(Request $request)
    {
        $data = $request->validate([
            'amount_paisa' => ['required', 'integer', 'min:1'],
            'payout_method_id' => ['nullable', 'integer'],
            'idempotency_key' => ['required', 'string', 'max:128'],
        ]);
        try {
            $this->instructors->approvedFor($request->user());
            $withdrawal = $this->withdrawals->request($request->user(), $data['amount_paisa'], $data['payout_method_id'] ?? null, $data['idempotency_key']);
        } catch (\InvalidArgumentException $e) {
            return $this->courseFail($request, new CourseException('courses_withdrawal_invalid', $e->getMessage()));
        } catch (\Throwable $e) {
            return $this->courseFail($request, $e);
        }

        return $this->courseOk($request, ['withdrawal' => ['uuid' => $withdrawal->uuid, 'amount_paisa' => $withdrawal->amount_paisa, 'status' => $withdrawal->status]],
            '/courses/instructor', __('app.courses.messages.settings_saved'), 201);
    }

    private function assertLessonFile(Request $request, string $type): void
    {
        $file = $request->file('file');
        if (! $file) {
            return;
        }
        $allowed = match ($type) {
            'video_upload' => ['mp4', 'webm', 'mov'],
            'pdf' => ['pdf'],
            default => [],
        };
        if ($allowed === [] || ! in_array(strtolower($file->getClientOriginalExtension()), $allowed, true)) {
            throw new CourseException('courses_file_invalid', __('app.courses.errors.file_invalid'));
        }
    }
}
