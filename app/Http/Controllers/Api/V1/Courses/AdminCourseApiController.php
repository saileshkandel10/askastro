<?php

namespace App\Http\Controllers\Api\V1\Courses;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\Web\Courses\AdminCourseController;
use App\Modules\Courses\Exceptions\CourseException;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseCategory;
use App\Modules\Courses\Models\CourseEnrollment;
use App\Modules\Courses\Models\CourseInstructor;
use App\Modules\Courses\Models\CourseReview;
use App\Modules\Courses\Services\CourseCatalogService;
use App\Modules\Courses\Services\CourseInstructorService;
use App\Modules\Courses\Services\CourseLearningService;
use App\Modules\Courses\Services\CoursePresenter;
use App\Modules\Courses\Services\CourseValidation;
use App\Modules\Settings\Models\Setting;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** API v1 admin Courses parity. */
class AdminCourseApiController extends ApiController
{
    public function __construct(
        private readonly CourseInstructorService $instructors,
        private readonly CourseCatalogService $catalog,
        private readonly CourseLearningService $learning,
        private readonly SettingsService $settings,
        private readonly AdminCourseController $web,
    ) {}

    public function reports(): JsonResponse
    {
        return $this->success(['reports' => $this->web->reports()]);
    }

    public function instructors(Request $request): JsonResponse
    {
        $instructors = CourseInstructor::query()->with(['documents', 'user'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('id')->limit(100)->get();

        return $this->success(['instructors' => $instructors->map(fn ($i) => CoursePresenter::instructor($i, admin: true))->all()]);
    }

    public function reviewInstructor(Request $request, CourseInstructor $instructor): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:start_review,approve,needs_correction,reject,suspend,reactivate'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);
        $instructor = $this->instructors->review($request->user(), $instructor, $data['action'], $data['reason'] ?? null);

        return $this->success(['instructor' => CoursePresenter::instructor($instructor, admin: true)]);
    }

    public function instructorCommission(Request $request, CourseInstructor $instructor): JsonResponse
    {
        $data = $request->validate(['commission_percent_bps' => ['nullable', 'integer', 'min:0', 'max:10000']]);
        $instructor = $this->instructors->setCommissionOverride($request->user(), $instructor, $data['commission_percent_bps'] ?? null);

        return $this->success(['instructor' => CoursePresenter::instructor($instructor, admin: true)]);
    }

    public function courses(Request $request): JsonResponse
    {
        $courses = Course::query()->with(['category', 'instructor', 'sections.lessons.quiz.questions.options', 'events.actor'])
            ->withCount(['lessons', 'enrollments' => fn ($q) => $q->whereIn('status', ['active', 'completed'])])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('id')->limit(100)->get();

        return $this->success(['courses' => $courses->map(fn ($c) => CoursePresenter::course($c, ['manage' => true]))->all()]);
    }

    public function reviewCourse(Request $request, Course $course): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:start_review,approve,changes_requested,reject,unpublish'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);
        $course = $this->catalog->adminReview($request->user(), $course, $data['action'], $data['reason'] ?? null);

        return $this->success(['course' => CoursePresenter::course($course, ['manage' => true])]);
    }

    public function categories(): JsonResponse
    {
        return $this->success(['categories' => CourseCategory::query()->withCount('courses')->orderBy('sort_order')->get()
            ->map(fn ($c) => CoursePresenter::category($c, admin: true))->all()]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $data = $request->validate(CourseValidation::category());
        $category = $this->catalog->storeCategory($request->user(), $data);

        return $this->success(['category' => CoursePresenter::category($category, admin: true)], null, 201);
    }

    public function updateCategory(Request $request, CourseCategory $category): JsonResponse
    {
        $data = $request->validate(CourseValidation::category());
        $category = $this->catalog->updateCategory($request->user(), $category, $data);

        return $this->success(['category' => CoursePresenter::category($category, admin: true)]);
    }

    public function destroyCategory(Request $request, CourseCategory $category): JsonResponse
    {
        $this->catalog->deleteCategory($request->user(), $category);

        return $this->success([]);
    }

    public function enrollments(Request $request): JsonResponse
    {
        $enrollments = CourseEnrollment::query()->with(['course', 'user'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('id')->limit(100)->get();

        return $this->success(['enrollments' => $enrollments->map(fn ($e) => CoursePresenter::enrollment($e, admin: true))->all()]);
    }

    public function refundEnrollment(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        $enrollment = CourseEnrollment::query()->where('uuid', $uuid)
            ->with(['course', 'instructor.user', 'user', 'certificate'])->first();
        if (! $enrollment) {
            throw new CourseException('courses_not_found', __('app.courses.errors.not_found'), 404);
        }
        $refund = $this->learning->refund($request->user(), $enrollment, $data['reason'] ?? null, force: true);

        return $this->success([
            'refund' => ['uuid' => $refund->uuid, 'amount_paisa' => $refund->amount_paisa, 'breakdown' => $refund->breakdown],
            'enrollment' => CoursePresenter::enrollment($enrollment->fresh(), admin: true),
        ]);
    }

    public function reviews(): JsonResponse
    {
        $reviews = CourseReview::query()->with(['user', 'course'])->latest('id')->limit(100)->get();

        return $this->success(['reviews' => $reviews->map(fn ($r) => CoursePresenter::review($r) + ['course_title' => $r->course?->localizedTitle()])->all()]);
    }

    public function moderateReview(Request $request, CourseReview $review): JsonResponse
    {
        $data = $request->validate(['status' => ['required', 'in:published,hidden']]);
        $review = $this->learning->moderateReview($request->user(), $review, $data['status']);

        return $this->success(['review' => CoursePresenter::review($review)]);
    }

    public function settings(): JsonResponse
    {
        return $this->success(['settings' => $this->web->courseSettings()]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'commission_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'refund_window_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'refund_max_progress_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'earning_settlement_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'signed_url_minutes' => ['nullable', 'integer', 'min:1', 'max:10080'],
            'terms_version' => ['nullable', 'string', 'max:20'],
            'terms_text' => ['nullable', 'string', 'max:20000'],
        ]);
        foreach ($data as $key => $value) {
            if ($value === null) {
                continue;
            }
            $setting = Setting::query()->where('key', 'courses.'.$key)->first();
            if ($setting) {
                $setting->update(['value' => Setting::encodeValue($value)]);
            }
        }
        $this->settings->forgetCache();

        return $this->success(['settings' => $this->web->courseSettings()]);
    }
}
