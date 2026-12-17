<?php

namespace App\Http\Controllers\Web\Courses;

use App\Http\Controllers\Concerns\CourseResponses;
use App\Modules\Platform\Services\PublicDataCache;
use App\Http\Controllers\Controller;
use App\Modules\Courses\Exceptions\CourseException;
use App\Modules\Courses\Models\CourseCategory;
use App\Modules\Courses\Models\CourseInstructor;
use App\Modules\Courses\Models\CourseLesson;
use App\Modules\Courses\Services\CourseCatalogService;
use App\Modules\Courses\Services\CourseLearningService;
use App\Modules\Courses\Services\CoursePresenter;
use App\Modules\Finance\Services\WalletService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Public course discovery, detail, certificate verification, lesson files. */
class CourseController extends Controller
{
    use CourseResponses;

    public function __construct(
        private readonly CourseCatalogService $catalog,
        private readonly CourseLearningService $learning,
        private readonly WalletService $wallets,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->only(['search', 'category', 'instructor', 'difficulty', 'language', 'free', 'max_price_paisa', 'sort']);
        $courses = $this->catalog->discover($filters, 12);

        return Inertia::render('Courses/Index', [
            'courses' => collect($courses->items())->map(fn ($c) => CoursePresenter::course($c))->all(),
            'pagination' => [
                'current_page' => $courses->currentPage(), 'last_page' => $courses->lastPage(),
                'per_page' => $courses->perPage(), 'total' => $courses->total(),
            ],
            'categories' => PublicDataCache::courseCategories()
                ->map(fn ($c) => CoursePresenter::category($c))->all(),
            'instructors' => CourseInstructor::query()->where('status', 'approved')->orderBy('display_name')->get()
                ->map(fn ($i) => ['id' => $i->id, 'display_name' => $i->display_name, 'slug' => $i->slug])->all(),
            'filters' => $filters,
            'enabled' => $this->catalog->enabled(),
        ]);
    }

    public function show(Request $request, string $slug): Response
    {
        try {
            $course = $this->catalog->publicCourse($slug);
        } catch (CourseException) {
            abort(404);
        }
        $user = $request->user();
        $enrollment = $user ? $this->learning->activeEnrollment($user, $course) : null;
        $wallet = $user ? $this->wallets->customerWallet($user) : null;

        return Inertia::render('Courses/Show', [
            'course' => CoursePresenter::course($course, [
                'learn' => $enrollment !== null,
                'file_url' => fn (CourseLesson $l) => $this->learning->canAccessLesson($user, $l) ? $this->lessonFileUrl($l) : null,
            ]),
            'enrollment' => $enrollment ? CoursePresenter::enrollment($enrollment) : null,
            'wallet' => $wallet ? ['available_paisa' => $wallet->available_paisa, 'promo_paisa' => $wallet->promo_paisa] : null,
            'enabled' => $this->catalog->enabled(),
        ]);
    }

    /** Public certificate verification by code. */
    public function verifyCertificate(Request $request, string $code): Response
    {
        $certificate = $this->learning->verifyCertificate($code);

        return Inertia::render('Courses/VerifyCertificate', [
            'code' => strtoupper($code),
            'certificate' => $certificate ? CoursePresenter::certificate($certificate) : null,
        ]);
    }

    /**
     * Authorized private lesson file (signed URL + access re-check).
     * Preview lessons of published courses are public; enrolled students,
     * the owning instructor and catalog admins may access the rest.
     */
    public function lessonFile(Request $request, CourseLesson $lesson)
    {
        $lesson->load(['course.instructor']);
        if (! $this->learning->canAccessLesson($request->user(), $lesson)) {
            abort(403);
        }

        return $this->streamLessonFile($request, $lesson);
    }
}
