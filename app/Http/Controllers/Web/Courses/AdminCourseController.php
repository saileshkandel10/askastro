<?php

namespace App\Http\Controllers\Web\Courses;

use App\Http\Controllers\Concerns\CourseResponses;
use App\Http\Controllers\Controller;
use App\Modules\Courses\Exceptions\CourseException;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseCategory;
use App\Modules\Courses\Models\CourseEnrollment;
use App\Modules\Courses\Models\CourseInstructor;
use App\Modules\Courses\Models\CourseRefund;
use App\Modules\Courses\Models\CourseReview;
use App\Modules\Courses\Services\CourseCatalogService;
use App\Modules\Courses\Services\CourseInstructorService;
use App\Modules\Courses\Services\CourseLearningService;
use App\Modules\Courses\Services\CoursePresenter;
use App\Modules\Courses\Services\CourseValidation;
use App\Modules\Settings\Models\Setting;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Admin: reports, instructors, course review, categories, enrollments, refunds, settings. */
class AdminCourseController extends Controller
{
    use CourseResponses;

    public function __construct(
        private readonly CourseInstructorService $instructors,
        private readonly CourseCatalogService $catalog,
        private readonly CourseLearningService $learning,
        private readonly SettingsService $settings,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Courses/Admin/Index', [
            'reports' => $this->reports(),
            'courses' => Course::query()->with(['category', 'instructor', 'sections.lessons.quiz.questions.options', 'events.actor'])
                ->withCount(['lessons', 'enrollments' => fn ($q) => $q->whereIn('status', ['active', 'completed'])])
                ->latest('id')->limit(100)->get()
                ->map(fn ($c) => CoursePresenter::course($c, ['manage' => true]))->all(),
            'categories' => CourseCategory::query()->withCount('courses')->orderBy('sort_order')->get()
                ->map(fn ($c) => CoursePresenter::category($c, admin: true))->all(),
            'enrollments' => CourseEnrollment::query()->with(['course', 'user'])->latest('id')->limit(100)->get()
                ->map(fn ($e) => CoursePresenter::enrollment($e, admin: true))->all(),
            'reviews' => CourseReview::query()->with(['user', 'course'])->latest('id')->limit(50)->get()
                ->map(fn ($r) => CoursePresenter::review($r) + ['course_title' => $r->course?->localizedTitle()])->all(),
            'settings' => $this->courseSettings(),
        ]);
    }

    public function reports(): array
    {
        $enrollments = CourseEnrollment::query();

        return [
            'instructors_total' => CourseInstructor::query()->count(),
            'instructors_approved' => CourseInstructor::query()->where('status', 'approved')->count(),
            'instructors_pending' => CourseInstructor::query()->whereIn('status', ['submitted', 'under_review'])->count(),
            'courses_total' => Course::query()->count(),
            'courses_published' => Course::query()->where('status', 'published')->count(),
            'courses_pending_review' => Course::query()->whereIn('status', ['submitted', 'under_review'])->count(),
            'enrollments_active' => (clone $enrollments)->whereIn('status', ['active', 'completed'])->count(),
            'enrollments_completed' => (clone $enrollments)->where('status', 'completed')->count(),
            'gross_paisa' => (int) (clone $enrollments)->whereIn('status', ['active', 'completed'])->sum('price_paisa'),
            'commission_paisa' => (int) (clone $enrollments)->whereIn('status', ['active', 'completed'])->sum('commission_paisa'),
            'instructor_net_paisa' => (int) (clone $enrollments)->whereIn('status', ['active', 'completed'])->sum('instructor_net_paisa'),
            'refunds_count' => CourseRefund::query()->count(),
            'refunded_paisa' => (int) CourseRefund::query()->sum('amount_paisa'),
            'reviews_count' => CourseReview::query()->where('status', 'published')->count(),
            'rating_avg' => ($avg = CourseReview::query()->where('status', 'published')->avg('rating')) !== null ? round((float) $avg, 2) : null,
        ];
    }

    public function instructors(Request $request): Response
    {
        $instructors = CourseInstructor::query()->with(['documents', 'user'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('id')->limit(100)->get();

        return Inertia::render('Courses/Admin/Instructors', [
            'instructors' => $instructors->map(fn ($i) => CoursePresenter::instructor($i, admin: true))->all(),
            'filters' => $request->only(['status']),
        ]);
    }

    public function reviewInstructor(Request $request, CourseInstructor $instructor)
    {
        $data = $request->validate([
            'action' => ['required', 'in:start_review,approve,needs_correction,reject,suspend,reactivate'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);
        try {
            $instructor = $this->instructors->review($request->user(), $instructor, $data['action'], $data['reason'] ?? null);
        } catch (\Throwable $e) {
            return $this->courseFail($request, $e);
        }

        return $this->courseOk($request, ['instructor' => CoursePresenter::instructor($instructor, admin: true)],
            '/admin/courses/instructors', __('app.courses.messages.instructor_reviewed'));
    }

    public function instructorCommission(Request $request, CourseInstructor $instructor)
    {
        $data = $request->validate(['commission_percent_bps' => ['nullable', 'integer', 'min:0', 'max:10000']]);
        $instructor = $this->instructors->setCommissionOverride($request->user(), $instructor, $data['commission_percent_bps'] ?? null);

        return $this->courseOk($request, ['instructor' => CoursePresenter::instructor($instructor, admin: true)],
            '/admin/courses/instructors', __('app.courses.messages.settings_saved'));
    }

    public function reviewCourse(Request $request, Course $course)
    {
        $data = $request->validate([
            'action' => ['required', 'in:start_review,approve,changes_requested,reject,unpublish'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);
        try {
            $course = $this->catalog->adminReview($request->user(), $course, $data['action'], $data['reason'] ?? null);
        } catch (\Throwable $e) {
            return $this->courseFail($request, $e);
        }

        return $this->courseOk($request, ['course' => CoursePresenter::course($course, ['manage' => true])],
            '/admin/courses', __('app.courses.messages.course_reviewed'));
    }

    public function storeCategory(Request $request)
    {
        $data = $request->validate(CourseValidation::category());
        $category = $this->catalog->storeCategory($request->user(), $data);

        return $this->courseOk($request, ['category' => CoursePresenter::category($category, admin: true)],
            '/admin/courses', __('app.courses.messages.category_saved'), 201);
    }

    public function updateCategory(Request $request, CourseCategory $category)
    {
        $data = $request->validate(CourseValidation::category());
        $category = $this->catalog->updateCategory($request->user(), $category, $data);

        return $this->courseOk($request, ['category' => CoursePresenter::category($category, admin: true)],
            '/admin/courses', __('app.courses.messages.category_saved'));
    }

    public function destroyCategory(Request $request, CourseCategory $category)
    {
        $this->catalog->deleteCategory($request->user(), $category);

        return $this->courseOk($request, [], '/admin/courses', __('app.courses.messages.category_deleted'));
    }

    public function refundEnrollment(Request $request, string $uuid)
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        try {
            $enrollment = CourseEnrollment::query()->where('uuid', $uuid)
                ->with(['course', 'instructor.user', 'user', 'certificate'])
                ->firstOr(fn () => throw new CourseException('courses_not_found', __('app.courses.errors.not_found'), 404));
            $refund = $this->learning->refund($request->user(), $enrollment, $data['reason'] ?? null, force: true);
        } catch (\Throwable $e) {
            return $this->courseFail($request, $e);
        }

        return $this->courseOk($request, [
            'refund' => ['uuid' => $refund->uuid, 'amount_paisa' => $refund->amount_paisa, 'breakdown' => $refund->breakdown],
            'enrollment' => CoursePresenter::enrollment($enrollment->fresh(), admin: true),
        ], '/admin/courses', __('app.courses.messages.refund_issued'));
    }

    public function moderateReview(Request $request, CourseReview $review)
    {
        $data = $request->validate(['status' => ['required', 'in:published,hidden']]);
        $review = $this->learning->moderateReview($request->user(), $review, $data['status']);

        return $this->courseOk($request, ['review' => CoursePresenter::review($review)],
            '/admin/courses', __('app.courses.messages.review_moderated'));
    }

    public function updateSettings(Request $request)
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

        return $this->courseOk($request, ['settings' => $this->courseSettings()],
            '/admin/courses', __('app.courses.messages.settings_saved'));
    }

    public function courseSettings(): array
    {
        return [
            'enabled' => (bool) $this->settings->get('courses.enabled', true),
            'commission_percent' => (float) $this->settings->get('courses.commission_percent', 30),
            'refund_window_days' => (int) $this->settings->get('courses.refund_window_days', 7),
            'refund_max_progress_percent' => (int) $this->settings->get('courses.refund_max_progress_percent', 20),
            'earning_settlement_days' => (int) $this->settings->get('courses.earning_settlement_days', 7),
            'signed_url_minutes' => (int) $this->settings->get('courses.signed_url_minutes', 60),
            'terms_version' => (string) $this->settings->get('courses.terms_version', '1.0'),
            'terms_text' => (string) $this->settings->get('courses.terms_text', ''),
        ];
    }
}
