<?php

namespace App\Http\Controllers\Web\Courses;

use App\Http\Controllers\Concerns\CourseResponses;
use App\Http\Controllers\Controller;
use App\Modules\Courses\Exceptions\CourseException;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseCertificate;
use App\Modules\Courses\Models\CourseEnrollment;
use App\Modules\Courses\Models\CourseLesson;
use App\Modules\Courses\Models\CourseLessonProgress;
use App\Modules\Courses\Services\CourseCatalogService;
use App\Modules\Courses\Services\CourseCertificatePdfService;
use App\Modules\Courses\Services\CourseLearningService;
use App\Modules\Courses\Services\CoursePresenter;
use App\Modules\Courses\Services\CourseValidation;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Student learning: enroll, my learning, player, quiz, assignments, reviews, refunds, certificates. */
class LearningController extends Controller
{
    use CourseResponses;

    public function __construct(
        private readonly CourseCatalogService $catalog,
        private readonly CourseLearningService $learning,
        private readonly CourseCertificatePdfService $certificatePdf,
    ) {}

    public function enroll(Request $request, string $slug)
    {
        $data = $request->validate(['idempotency_key' => ['nullable', 'string', 'max:140'], 'coupon_code' => ['nullable', 'string', 'max:60']]);
        try {
            $course = $this->catalog->publicCourse($slug);
            $enrollment = $this->learning->enroll($request->user(), $course, $data['idempotency_key'] ?? null, $data['coupon_code'] ?? null);
        } catch (\Throwable $e) {
            return $this->courseFail($request, $e);
        }

        return $this->courseOk($request, ['enrollment' => CoursePresenter::enrollment($enrollment)],
            '/courses/learn/'.$course->slug, __('app.courses.messages.enrolled'), 201);
    }

    public function myLearning(Request $request): Response
    {
        $enrollments = CourseEnrollment::query()
            ->where('user_id', $request->user()->id)
            ->with(['course.category', 'course.instructor', 'certificate'])
            ->latest('id')->get();

        return Inertia::render('Courses/MyLearning', [
            'enrollments' => $enrollments->map(fn ($e) => CoursePresenter::enrollment($e))->all(),
        ]);
    }

    /** Player page: curriculum + selected lesson (enrolled or preview). */
    public function learn(Request $request, string $slug): Response
    {
        try {
            $course = $this->catalog->publicCourse($slug);
        } catch (CourseException) {
            // Enrolled students keep access even if the course left the
            // catalog for re-review / was unpublished.
            $course = Course::query()->where('slug', $slug)
                ->with(['category', 'instructor', 'sections.lessons.quiz.questions.options'])
                ->firstOr(fn () => abort(404));
            if (! $this->learning->activeEnrollment($request->user(), $course)) {
                abort(404);
            }
        }
        $course->loadMissing('sections.lessons.quiz.questions.options');
        $enrollment = $this->learning->activeEnrollment($request->user(), $course);
        $progress = $enrollment
            ? CourseLessonProgress::query()->where('enrollment_id', $enrollment->id)->pluck('status', 'lesson_id')->all()
            : [];
        $attempts = $enrollment
            ? $enrollment->attempts()->with('quiz.questions.options')->latest('id')->limit(50)->get()
            : collect();
        $submissions = $enrollment
            ? $enrollment->submissions()->with('lesson')->latest('id')->limit(50)->get()
            : collect();
        $certificate = $enrollment ? $this->learning->maybeIssueCertificate($enrollment) : null;

        return Inertia::render('Courses/Learn', [
            'course' => CoursePresenter::course($course, [
                'learn' => $enrollment !== null,
                'progress' => $progress,
                'file_url' => fn (CourseLesson $l) => $this->learning->canAccessLesson($request->user(), $l) ? $this->lessonFileUrl($l) : null,
            ]),
            'enrollment' => $enrollment ? CoursePresenter::enrollment($enrollment->fresh()) : null,
            'attempts' => $attempts->map(fn ($a) => CoursePresenter::attempt($a))->all(),
            'submissions' => $submissions->map(fn ($s) => CoursePresenter::submission($s))->all(),
            'certificate' => $certificate ? CoursePresenter::certificate($certificate) : null,
            'certificate_eligible' => $enrollment ? $this->learning->certificateEligible($enrollment) : false,
        ]);
    }

    public function progress(Request $request, CourseLesson $lesson)
    {
        $data = $request->validate([
            'completed' => ['nullable', 'boolean'],
            'position_seconds' => ['nullable', 'integer', 'min:0', 'max:86400'],
        ]);
        try {
            $lesson->load('course.instructor');
            $enrollment = $this->learning->recordProgress(
                $request->user(), $lesson, (bool) ($data['completed'] ?? false), (int) ($data['position_seconds'] ?? 0),
            );
        } catch (\Throwable $e) {
            return $this->courseFail($request, $e);
        }

        return $this->courseOk($request, ['enrollment' => CoursePresenter::enrollment($enrollment)],
            url()->previous(), __('app.courses.messages.progress_saved'));
    }

    public function attemptQuiz(Request $request, CourseLesson $lesson)
    {
        $data = $request->validate([
            'answers' => ['nullable', 'array'],
            'answers.*' => ['array'],
            'answers.*.*' => ['integer'],
        ]);
        try {
            $lesson->load('course.instructor');
            $attempt = $this->learning->attemptQuiz($request->user(), $lesson, $data['answers'] ?? []);
        } catch (\Throwable $e) {
            return $this->courseFail($request, $e);
        }

        return $this->courseOk($request, ['attempt' => CoursePresenter::attempt($attempt)],
            url()->previous(), __($attempt->passed ? 'app.courses.messages.quiz_passed' : 'app.courses.messages.quiz_failed'), 201);
    }

    public function submitAssignment(Request $request, CourseLesson $lesson)
    {
        $data = $request->validate(CourseValidation::assignment());
        try {
            $lesson->load('course.instructor');
            $submission = $this->learning->submitAssignment(
                $request->user(), $lesson, $data['content'] ?? null, $request->file('file'),
            );
        } catch (\Throwable $e) {
            return $this->courseFail($request, $e);
        }

        return $this->courseOk($request, ['submission' => CoursePresenter::submission($submission)],
            url()->previous(), __('app.courses.messages.assignment_submitted'), 201);
    }

    public function review(Request $request, string $slug)
    {
        $data = $request->validate(CourseValidation::review());
        try {
            $course = Course::query()->where('slug', $slug)->firstOr(fn () => abort(404));
            $review = $this->learning->review($request->user(), $course, $data);
        } catch (\Throwable $e) {
            return $this->courseFail($request, $e);
        }

        return $this->courseOk($request, ['review' => CoursePresenter::review($review)],
            url()->previous(), __('app.courses.messages.review_saved'), 201);
    }

    public function refund(Request $request, string $uuid)
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        try {
            $enrollment = CourseEnrollment::query()
                ->where('uuid', $uuid)->where('user_id', $request->user()->id)
                ->with(['course', 'instructor.user', 'user', 'certificate'])
                ->firstOr(fn () => throw new CourseException('courses_not_found', __('app.courses.errors.not_found'), 404));
            $refund = $this->learning->refund($request->user(), $enrollment, $data['reason'] ?? null);
        } catch (\Throwable $e) {
            return $this->courseFail($request, $e);
        }

        return $this->courseOk($request, [
            'refund' => ['uuid' => $refund->uuid, 'amount_paisa' => $refund->amount_paisa],
            'enrollment' => CoursePresenter::enrollment($enrollment->fresh()),
        ], '/courses/my-learning', __('app.courses.messages.refund_issued'));
    }

    public function certificatePdf(Request $request, string $uuid)
    {
        $certificate = CourseCertificate::query()
            ->where('uuid', $uuid)->where('user_id', $request->user()->id)
            ->whereNull('revoked_at')->firstOrFail();

        return response($this->certificatePdf->pdf($certificate), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="askastro-certificate-'.$certificate->verification_code.'.pdf"',
        ]);
    }
}
