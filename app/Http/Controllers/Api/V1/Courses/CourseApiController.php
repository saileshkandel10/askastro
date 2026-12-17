<?php

namespace App\Http\Controllers\Api\V1\Courses;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\Concerns\CourseResponses;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Courses\Exceptions\CourseException;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseAssignmentSubmission;
use App\Modules\Courses\Models\CourseCategory;
use App\Modules\Courses\Models\CourseCertificate;
use App\Modules\Courses\Models\CourseEnrollment;
use App\Modules\Courses\Models\CourseInstructor;
use App\Modules\Courses\Models\CourseInstructorDocument;
use App\Modules\Courses\Models\CourseLesson;
use App\Modules\Courses\Models\CourseLessonProgress;
use App\Modules\Courses\Models\CourseQuizAttempt;
use App\Modules\Courses\Models\CourseReview;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Services\CourseCatalogService;
use App\Modules\Courses\Services\CourseCertificatePdfService;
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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** API v1 Courses parity: catalog, enroll, learn, quiz, certificate, instructor. */
class CourseApiController extends ApiController
{
    use CourseResponses;

    public function __construct(
        private readonly CourseCatalogService $catalog,
        private readonly CourseLearningService $learning,
        private readonly CourseInstructorService $instructors,
        private readonly CourseCertificatePdfService $certificatePdf,
        private readonly WalletService $wallets,
        private readonly WithdrawalService $withdrawals,
        private readonly SettingsService $settings,
        private readonly AuditLogger $audit,
    ) {}

    // ---- Public catalog ---------------------------------------------------------

    public function categories(): JsonResponse
    {
        return $this->success(['categories' => CourseCategory::query()->where('is_active', true)->orderBy('sort_order')->get()
            ->map(fn ($c) => CoursePresenter::category($c))->all()]);
    }

    public function courses(Request $request): JsonResponse
    {
        $filters = $request->only(['search', 'category', 'instructor', 'difficulty', 'language', 'free', 'max_price_paisa', 'sort']);
        $courses = $this->catalog->discover($filters, $this->perPage($request));

        return $this->success([
            'courses' => collect($courses->items())->map(fn ($c) => CoursePresenter::course($c))->all(),
            'pagination' => $this->pagination($courses),
            'enabled' => $this->catalog->enabled(),
        ]);
    }

    public function course(Request $request, string $slug): JsonResponse
    {
        $course = $this->catalog->publicCourse($slug);
        $user = $request->user();
        $enrollment = $user ? $this->learning->activeEnrollment($user, $course) : null;

        return $this->success([
            'course' => CoursePresenter::course($course, [
                'learn' => $enrollment !== null,
                'file_url' => fn (CourseLesson $l) => $this->learning->canAccessLesson($user, $l) ? $this->lessonFileUrl($l) : null,
            ]),
            'enrollment' => $enrollment ? CoursePresenter::enrollment($enrollment) : null,
        ]);
    }

    public function verifyCertificate(string $code): JsonResponse
    {
        $certificate = $this->learning->verifyCertificate($code);
        if (! $certificate) {
            throw new CourseException('courses_certificate_not_found', __('app.courses.errors.certificate_not_found'), 404);
        }

        return $this->success(['certificate' => CoursePresenter::certificate($certificate), 'valid' => true]);
    }

    // ---- Student ------------------------------------------------------------------

    public function enroll(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate(['idempotency_key' => ['nullable', 'string', 'max:140'], 'coupon_code' => ['nullable', 'string', 'max:60']]);
        $course = $this->catalog->publicCourse($slug);
        $enrollment = $this->learning->enroll($request->user(), $course, $data['idempotency_key'] ?? null, $data['coupon_code'] ?? null);

        return $this->success(['enrollment' => CoursePresenter::enrollment($enrollment)], __('app.courses.messages.enrolled'), 201);
    }

    public function myLearning(Request $request): JsonResponse
    {
        $enrollments = CourseEnrollment::query()->where('user_id', $request->user()->id)
            ->with(['course.category', 'course.instructor', 'certificate'])->latest('id')->get();

        return $this->success(['enrollments' => $enrollments->map(fn ($e) => CoursePresenter::enrollment($e))->all()]);
    }

    public function learn(Request $request, string $slug): JsonResponse
    {
        try {
            $course = $this->catalog->publicCourse($slug);
        } catch (CourseException) {
            $course = Course::query()->where('slug', $slug)
                ->with(['category', 'instructor', 'sections.lessons.quiz.questions.options'])->first();
            if (! $course || ! $this->learning->activeEnrollment($request->user(), $course)) {
                throw new CourseException('courses_not_found', __('app.courses.errors.not_found'), 404);
            }
        }
        $course->loadMissing('sections.lessons.quiz.questions.options');
        $enrollment = $this->learning->activeEnrollment($request->user(), $course);
        $progress = $enrollment
            ? CourseLessonProgress::query()->where('enrollment_id', $enrollment->id)->pluck('status', 'lesson_id')->all()
            : [];
        $certificate = $enrollment ? $this->learning->maybeIssueCertificate($enrollment) : null;

        return $this->success([
            'course' => CoursePresenter::course($course, [
                'learn' => $enrollment !== null,
                'progress' => $progress,
                'file_url' => fn (CourseLesson $l) => $this->learning->canAccessLesson($request->user(), $l) ? $this->lessonFileUrl($l) : null,
            ]),
            'enrollment' => $enrollment ? CoursePresenter::enrollment($enrollment->fresh()) : null,
            'attempts' => $enrollment
                ? $enrollment->attempts()->with('quiz.questions.options')->latest('id')->limit(50)->get()
                    ->map(fn ($a) => CoursePresenter::attempt($a))->all() : [],
            'submissions' => $enrollment
                ? $enrollment->submissions()->with('lesson')->latest('id')->limit(50)->get()
                    ->map(fn ($s) => CoursePresenter::submission($s))->all() : [],
            'certificate' => $certificate ? CoursePresenter::certificate($certificate) : null,
            'certificate_eligible' => $enrollment ? $this->learning->certificateEligible($enrollment) : false,
        ]);
    }

    public function lesson(Request $request, CourseLesson $lesson): JsonResponse
    {
        $lesson->load(['course.instructor', 'quiz.questions.options']);
        $this->learning->assertLessonAccess($request->user(), $lesson);

        return $this->success(['lesson' => CoursePresenter::lesson($lesson, [
            'learn' => true,
            'file_url' => fn (CourseLesson $l) => $this->lessonFileUrl($l),
        ])]);
    }

    public function progress(Request $request, CourseLesson $lesson): JsonResponse
    {
        $data = $request->validate([
            'completed' => ['nullable', 'boolean'],
            'position_seconds' => ['nullable', 'integer', 'min:0', 'max:86400'],
        ]);
        $lesson->load('course.instructor');
        $enrollment = $this->learning->recordProgress($request->user(), $lesson, (bool) ($data['completed'] ?? false), (int) ($data['position_seconds'] ?? 0));

        return $this->success(['enrollment' => CoursePresenter::enrollment($enrollment)]);
    }

    public function attemptQuiz(Request $request, CourseLesson $lesson): JsonResponse
    {
        $data = $request->validate(['answers' => ['nullable', 'array'], 'answers.*' => ['array'], 'answers.*.*' => ['integer']]);
        $lesson->load('course.instructor');
        $attempt = $this->learning->attemptQuiz($request->user(), $lesson, $data['answers'] ?? []);

        return $this->success(['attempt' => CoursePresenter::attempt($attempt)], null, 201);
    }

    public function submitAssignment(Request $request, CourseLesson $lesson): JsonResponse
    {
        $data = $request->validate(CourseValidation::assignment());
        $lesson->load('course.instructor');
        $submission = $this->learning->submitAssignment($request->user(), $lesson, $data['content'] ?? null, $request->file('file'));

        return $this->success(['submission' => CoursePresenter::submission($submission)], null, 201);
    }

    public function review(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate(CourseValidation::review());
        $course = Course::query()->where('slug', $slug)->first();
        if (! $course) {
            throw new CourseException('courses_not_found', __('app.courses.errors.not_found'), 404);
        }
        $review = $this->learning->review($request->user(), $course, $data);

        return $this->success(['review' => CoursePresenter::review($review)], null, 201);
    }

    public function refund(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        $enrollment = CourseEnrollment::query()->where('uuid', $uuid)->where('user_id', $request->user()->id)
            ->with(['course', 'instructor.user', 'user', 'certificate'])->first();
        if (! $enrollment) {
            throw new CourseException('courses_not_found', __('app.courses.errors.not_found'), 404);
        }
        $refund = $this->learning->refund($request->user(), $enrollment, $data['reason'] ?? null);

        return $this->success([
            'refund' => ['uuid' => $refund->uuid, 'amount_paisa' => $refund->amount_paisa],
            'enrollment' => CoursePresenter::enrollment($enrollment->fresh()),
        ]);
    }

    public function certificatePdf(Request $request, string $uuid)
    {
        $certificate = CourseCertificate::query()->where('uuid', $uuid)
            ->where('user_id', $request->user()->id)->whereNull('revoked_at')->firstOrFail();

        return response($this->certificatePdf->pdf($certificate), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="askastro-certificate-'.$certificate->verification_code.'.pdf"',
        ]);
    }

    // ---- Instructor application ------------------------------------------------------

    public function instructorApplication(Request $request): JsonResponse
    {
        $instructor = $this->instructors->forUser($request->user())->load('documents');

        return $this->success([
            'instructor' => CoursePresenter::instructor($instructor, self: true),
            'terms_version' => (string) $this->settings->get('courses.terms_version', '1.0'),
            'terms_text' => (string) $this->settings->get('courses.terms_text', ''),
        ]);
    }

    public function updateInstructorApplication(Request $request): JsonResponse
    {
        $data = $request->validate(CourseValidation::instructorApplication());
        $instructor = $this->instructors->updateApplication($request->user(), $data);

        return $this->success(['instructor' => CoursePresenter::instructor($instructor, self: true)]);
    }

    public function submitInstructorApplication(Request $request): JsonResponse
    {
        $instructor = $this->instructors->submit($request->user());

        return $this->success(['instructor' => CoursePresenter::instructor($instructor, self: true)]);
    }

    public function storeInstructorDocument(Request $request): JsonResponse
    {
        $data = $request->validate(CourseValidation::document());
        $document = $this->instructors->storeDocument($request->user(), $request->file('file'), $data['type']);

        return $this->success(['document' => ['id' => $document->id, 'type' => $document->type]], null, 201);
    }

    public function destroyInstructorDocument(Request $request, CourseInstructorDocument $document): JsonResponse
    {
        $this->instructors->deleteDocument($request->user(), $document);

        return $this->success([]);
    }

    public function downloadInstructorDocument(Request $request, CourseInstructorDocument $document)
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

    // ---- Instructor dashboard / building ------------------------------------------------

    public function instructorDashboard(Request $request): JsonResponse
    {
        $instructor = $this->instructors->approvedFor($request->user());
        $courses = $instructor->courses()->with(['category', 'instructor', 'sections.lessons.quiz.questions.options', 'events.actor'])
            ->withCount(['lessons', 'enrollments' => fn ($q) => $q->whereIn('status', ['active', 'completed'])])
            ->latest('id')->get();
        $courseIds = $courses->pluck('id');
        $enrollments = CourseEnrollment::query()->whereIn('course_id', $courseIds)->with(['course', 'user'])->latest('id')->limit(100)->get();
        $submissions = CourseAssignmentSubmission::query()
            ->whereHas('lesson', fn ($q) => $q->whereIn('course_id', $courseIds))
            ->with(['lesson.course', 'user'])->latest('id')->limit(100)->get();
        $attempts = CourseQuizAttempt::query()
            ->whereHas('lesson', fn ($q) => $q->whereIn('course_id', $courseIds))->latest('id')->limit(100)->get();
        $reviews = CourseReview::query()->whereIn('course_id', $courseIds)->with(['user', 'course'])->latest('id')->limit(50)->get();
        $wallet = $this->wallets->earningsWallet($request->user());
        $earnings = AstrologerEarning::query()->where('wallet_id', $wallet->id)->where('service', 'courses')->latest('id')->limit(50)->get();

        return $this->success([
            'instructor' => CoursePresenter::instructor($instructor->load('documents'), self: true),
            'courses' => $courses->map(fn ($c) => CoursePresenter::course($c, ['manage' => true]))->all(),
            'categories' => CourseCategory::query()->where('is_active', true)->orderBy('sort_order')->get()
                ->map(fn ($c) => CoursePresenter::category($c))->all(),
            'enrollments' => $enrollments->map(fn ($e) => CoursePresenter::enrollment($e, admin: true))->all(),
            'submissions' => $submissions->map(fn ($s) => CoursePresenter::submission($s, manage: true))->all(),
            'attempts' => $attempts->map(fn ($a) => CoursePresenter::attempt($a))->all(),
            'reviews' => $reviews->map(fn ($r) => CoursePresenter::review($r) + ['course_title' => $r->course?->localizedTitle()])->all(),
            'wallet' => ['pending_paisa' => $wallet->pending_paisa, 'available_paisa' => $wallet->available_paisa, 'reserved_paisa' => $wallet->reserved_paisa],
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
            ],
        ]);
    }

    public function storeCourse(Request $request): JsonResponse
    {
        $data = $request->validate(CourseValidation::course());
        $instructor = $this->instructors->approvedFor($request->user());
        $course = $this->catalog->createCourse($instructor, $data);

        return $this->success(['course' => CoursePresenter::course($course, ['manage' => true])], null, 201);
    }

    public function updateCourse(Request $request, Course $course): JsonResponse
    {
        $data = $request->validate(CourseValidation::course(partial: true));
        $instructor = $this->instructors->approvedFor($request->user());
        $course = $this->catalog->updateCourse($instructor, $course, $data);

        return $this->success(['course' => CoursePresenter::course($course, ['manage' => true])]);
    }

    public function uploadThumbnail(Request $request, Course $course): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);
        $instructor = $this->instructors->approvedFor($request->user());
        $course = $this->catalog->uploadThumbnail($instructor, $course, $request->file('file'));

        return $this->success(['course' => CoursePresenter::course($course, ['manage' => true])]);
    }

    public function uploadTrailer(Request $request, Course $course): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:mp4,webm,mov', 'max:102400']]);
        $instructor = $this->instructors->approvedFor($request->user());
        $course = $this->catalog->uploadTrailer($instructor, $course, $request->file('file'));

        return $this->success(['course' => CoursePresenter::course($course, ['manage' => true])]);
    }

    public function transitionCourse(Request $request, Course $course): JsonResponse
    {
        $data = $request->validate(['action' => ['required', 'in:submit,publish,unpublish']]);
        $instructor = $this->instructors->approvedFor($request->user());
        $course = $this->catalog->instructorTransition($instructor, $course, $data['action']);

        return $this->success(['course' => CoursePresenter::course($course, ['manage' => true])]);
    }

    public function storeSection(Request $request, Course $course): JsonResponse
    {
        $data = $request->validate(CourseValidation::section());
        $instructor = $this->instructors->approvedFor($request->user());
        $section = $this->catalog->storeSection($instructor, $course, $data);

        return $this->success(['section' => CoursePresenter::section($section, ['manage' => true])], null, 201);
    }

    public function updateSection(Request $request, CourseSection $section): JsonResponse
    {
        $data = $request->validate(CourseValidation::section(partial: true));
        $instructor = $this->instructors->approvedFor($request->user());
        $section = $this->catalog->updateSection($instructor, $section, $data);

        return $this->success(['section' => CoursePresenter::section($section, ['manage' => true])]);
    }

    public function destroySection(Request $request, CourseSection $section): JsonResponse
    {
        $instructor = $this->instructors->approvedFor($request->user());
        $this->catalog->deleteSection($instructor, $section);

        return $this->success([]);
    }

    public function storeLesson(Request $request, Course $course): JsonResponse
    {
        $data = $request->validate(CourseValidation::lesson());
        $this->assertLessonFile($request, $data['type']);
        $instructor = $this->instructors->approvedFor($request->user());
        $lesson = $this->catalog->storeLesson($instructor, $course, $data, $request->file('file'));

        return $this->success(['lesson' => CoursePresenter::lesson($lesson, ['manage' => true])], null, 201);
    }

    public function updateLesson(Request $request, CourseLesson $lesson): JsonResponse
    {
        $data = $request->validate(CourseValidation::lesson(partial: true));
        $this->assertLessonFile($request, $data['type'] ?? $lesson->type);
        $instructor = $this->instructors->approvedFor($request->user());
        $lesson = $this->catalog->updateLesson($instructor, $lesson, $data, $request->file('file'));

        return $this->success(['lesson' => CoursePresenter::lesson($lesson, ['manage' => true])]);
    }

    public function destroyLesson(Request $request, CourseLesson $lesson): JsonResponse
    {
        $instructor = $this->instructors->approvedFor($request->user());
        $this->catalog->deleteLesson($instructor, $lesson);

        return $this->success([]);
    }

    public function gradeSubmission(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate(CourseValidation::grade());
        $instructor = $this->instructors->approvedFor($request->user());
        $submission = CourseAssignmentSubmission::query()->where('uuid', $uuid)
            ->with(['lesson.course.instructor', 'enrollment', 'user'])->first();
        if (! $submission) {
            throw new CourseException('courses_not_found', __('app.courses.errors.not_found'), 404);
        }
        $submission = $this->learning->gradeAssignment($instructor, $submission, $data);

        return $this->success(['submission' => CoursePresenter::submission($submission, manage: true)]);
    }

    public function storePayoutMethod(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:bank,esewa,khalti,fonepay'],
            'account_name' => ['required', 'string', 'max:128'],
            'account_number' => ['required', 'string', 'max:64'],
            'bank_name' => ['nullable', 'string', 'max:128'],
            'branch' => ['nullable', 'string', 'max:128'],
            'is_default' => ['nullable', 'boolean'],
        ]);
        $this->instructors->approvedFor($request->user());
        if (! empty($data['is_default'])) {
            AstrologerPayoutMethod::query()->where('user_id', $request->user()->id)->update(['is_default' => false]);
        }
        $method = AstrologerPayoutMethod::create(array_merge($data, ['user_id' => $request->user()->id, 'is_active' => true]));

        return $this->success(['payout_method' => ['id' => $method->id, 'type' => $method->type, 'masked_account' => $method->maskedAccount()]], null, 201);
    }

    public function withdraw(Request $request): JsonResponse
    {
        $data = $request->validate([
            'amount_paisa' => ['required', 'integer', 'min:1'],
            'payout_method_id' => ['nullable', 'integer'],
            'idempotency_key' => ['required', 'string', 'max:128'],
        ]);
        $this->instructors->approvedFor($request->user());
        try {
            $withdrawal = $this->withdrawals->request($request->user(), $data['amount_paisa'], $data['payout_method_id'] ?? null, $data['idempotency_key']);
        } catch (\InvalidArgumentException $e) {
            throw new CourseException('courses_withdrawal_invalid', $e->getMessage());
        }

        return $this->success(['withdrawal' => ['uuid' => $withdrawal->uuid, 'amount_paisa' => $withdrawal->amount_paisa, 'status' => $withdrawal->status]], null, 201);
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
