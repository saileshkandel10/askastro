<?php

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseCategory;
use App\Modules\Courses\Models\CourseCertificate;
use App\Modules\Courses\Models\CourseEnrollment;
use App\Modules\Courses\Models\CourseInstructor;
use App\Modules\Courses\Models\CourseLesson;
use App\Modules\Courses\Models\CourseQuizAttempt;
use App\Modules\Courses\Notifications\CourseNotification;
use App\Modules\Finance\Models\AstrologerEarning;
use App\Modules\Finance\Models\JournalLine;
use App\Modules\Finance\Services\LedgerService;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Settings\Models\Setting;
use App\Modules\Settings\Services\SettingsService;
use Database\Seeders\CoursesSeeder;
use Database\Seeders\FinanceSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed([FinanceSeeder::class, CoursesSeeder::class]);
});

function courseTestUser(string $role = 'customer', int $fundPaisa = 0): User
{
    $user = User::factory()->create();
    $user->assignRole($role);
    if ($fundPaisa > 0) {
        $wallets = app(WalletService::class);
        $wallets->adjust($wallets->customerWallet($user), $fundPaisa, 'test funds', 'courses-fund-'.$user->id.'-'.uniqid());
    }

    return $user;
}

function courseTestInstructor(array $overrides = []): CourseInstructor
{
    $user = courseTestUser('instructor');

    return CourseInstructor::create(array_merge([
        'user_id' => $user->id, 'status' => 'approved', 'display_name' => 'Guru '.uniqid(),
        'slug' => 'guru-'.uniqid(), 'headline' => 'Vedic astrologer', 'bio' => 'Bio',
        'languages' => ['en', 'ne'], 'contact_phone' => '9800000000',
        'payout_method' => 'bank', 'payout_details' => '1234567890',
        'terms_accepted_at' => now(), 'terms_version' => '1.0',
    ], $overrides));
}

/** Published course with preview text lesson, locked text lesson, quiz and assignment. */
function courseTestCourse(CourseInstructor $instructor, array $overrides = []): Course
{
    $category = CourseCategory::query()->firstOrCreate(['slug' => 'test-cat'], ['name_en' => 'Test Cat', 'is_active' => true]);
    $course = Course::create(array_merge([
        'instructor_id' => $instructor->id, 'category_id' => $category->id,
        'slug' => 'test-course-'.uniqid(),
        'title_en' => 'Vedic Foundations '.uniqid(), 'title_ne' => 'वैदिक आधार', 'title_hi' => 'वैदिक आधार',
        'description_en' => 'A test course', 'outcomes_en' => 'Learn charts',
        'difficulty' => 'beginner', 'language' => 'en',
        'price_paisa' => 100000, 'status' => 'published', 'published_at' => now(),
        'certificate_enabled' => true, 'certificate_min_progress_percent' => 100,
        'certificate_requires_quiz_pass' => true,
    ], $overrides));
    $section = $course->sections()->create(['title_en' => 'Module 1', 'sort_order' => 10]);
    $section->lessons()->create([
        'course_id' => $course->id, 'title_en' => 'Welcome', 'type' => 'text',
        'is_preview' => true, 'sort_order' => 10, 'content_en' => 'Preview content',
    ]);
    $section->lessons()->create([
        'course_id' => $course->id, 'title_en' => 'Deep lesson', 'type' => 'text',
        'is_preview' => false, 'sort_order' => 20, 'content_en' => 'Secret content',
    ]);
    $quizLesson = $section->lessons()->create([
        'course_id' => $course->id, 'title_en' => 'Check yourself', 'type' => 'quiz',
        'is_preview' => false, 'sort_order' => 30,
    ]);
    $quiz = $quizLesson->quiz()->create(['course_id' => $course->id, 'pass_percent' => 50, 'max_attempts' => 2]);
    $q1 = $quiz->questions()->create(['question_en' => 'Sun sign ruler?', 'type' => 'single', 'points' => 1, 'sort_order' => 10]);
    $q1->options()->create(['text_en' => 'Leo', 'is_correct' => true, 'sort_order' => 10]);
    $q1->options()->create(['text_en' => 'Cancer', 'is_correct' => false, 'sort_order' => 20]);
    $q2 = $quiz->questions()->create(['question_en' => 'Moon sign ruler?', 'type' => 'single', 'points' => 1, 'sort_order' => 20]);
    $q2->options()->create(['text_en' => 'Cancer', 'is_correct' => true, 'sort_order' => 10]);
    $q2->options()->create(['text_en' => 'Leo', 'is_correct' => false, 'sort_order' => 20]);
    $section->lessons()->create([
        'course_id' => $course->id, 'title_en' => 'Chart exercise', 'type' => 'assignment',
        'is_preview' => false, 'sort_order' => 40, 'content_en' => 'Draw a chart', 'assignment_max_score' => 100,
    ]);

    return $course->fresh(['sections.lessons.quiz.questions.options', 'instructor', 'category']);
}

function courseLedgerBalanced(): bool
{
    $debits = (int) JournalLine::sum('debit_paisa');
    $credits = (int) JournalLine::sum('credit_paisa');
    $reconciled = collect(app(LedgerService::class)->reconcileAll())->every(fn ($r) => $r['ok']);

    return $debits === $credits && $reconciled;
}

function courseSetSetting(string $key, mixed $value): void
{
    Setting::query()->where('key', $key)->update(['value' => Setting::encodeValue($value)]);
    app(SettingsService::class)->forgetCache();
}

test('public catalog lists only published courses of approved instructors, with search and filters', function () {
    $instructor = courseTestInstructor();
    $visible = courseTestCourse($instructor, ['title_en' => 'Kundli Basics Unique']);
    courseTestCourse($instructor, ['title_en' => 'Draft Course Unique', 'status' => 'draft']);
    $suspended = courseTestInstructor(['status' => 'suspended']);
    courseTestCourse($suspended, ['title_en' => 'Suspended Course Unique']);
    $free = courseTestCourse($instructor, ['title_en' => 'Free Intro Unique', 'price_paisa' => 0]);

    $this->get('/courses')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Courses/Index')->has('courses', 2));
    $this->get('/courses?search=Kundli')->assertOk()
        ->assertInertia(fn ($page) => $page->has('courses', 1)->where('courses.0.slug', $visible->slug));
    $this->get('/courses?free=1')->assertOk()
        ->assertInertia(fn ($page) => $page->has('courses', 1)->where('courses.0.slug', $free->slug));
    $this->get('/courses?search=nomatch')->assertOk()
        ->assertInertia(fn ($page) => $page->has('courses', 0));

    // Detail shows curriculum titles but not locked lesson content or quiz answers.
    $response = $this->get('/courses/'.$visible->slug)->assertOk();
    $response->assertInertia(fn ($page) => $page->component('Courses/Show')
        ->where('course.sections.0.lessons.0.content', 'Preview content')
        ->missing('course.sections.0.lessons.1.content')
        ->missing('course.sections.0.lessons.2.quiz'));
    expect($response->getContent())->not->toContain('Secret content')
        ->and($response->getContent())->not->toContain('is_correct');
});

test('no courses are seeded, only editable category names', function () {
    expect(Course::query()->count())->toBe(0)
        ->and(CourseCategory::query()->count())->toBe(8);
    $this->getJson('/api/v1/courses')->assertOk()->assertJsonPath('data.courses', []);
});

test('instructor onboarding state machine, KYC privacy, masked payout, role on approval only', function () {
    Notification::fake();
    Storage::fake('local');
    $admin = courseTestUser('admin');
    $applicant = courseTestUser('customer');

    $this->actingAs($applicant)->putJson('/courses/instructor/apply', [
        'display_name' => 'New Guru', 'headline' => 'Jyotish teacher', 'bio' => 'Long bio',
        'expertise' => ['kundli'], 'languages' => ['ne', 'en'],
        'contact_phone' => '9841000000', 'payout_method' => 'bank',
        'payout_details' => '9876543210', 'terms_accepted' => true,
    ])->assertOk()->assertJsonPath('data.instructor.payout_details_masked', '******3210')
        ->assertJsonMissingPath('data.instructor.payout_details');

    $instructor = CourseInstructor::query()->where('user_id', $applicant->id)->firstOrFail();
    expect($instructor->getRawOriginal('payout_details'))->not->toContain('9876543210')
        ->and($applicant->fresh()->hasPermission('courses.instructor.operate'))->toBeFalse();

    // Submit blocked without identity document.
    $this->actingAs($applicant)->postJson('/courses/instructor/apply/submit')->assertStatus(422);

    $this->actingAs($applicant)->postJson('/courses/instructor/apply/documents', [
        'type' => 'identity',
        'file' => UploadedFile::fake()->create('citizenship.pdf', 100, 'application/pdf'),
    ])->assertCreated();
    $document = $instructor->documents()->firstOrFail();
    Storage::disk('local')->assertExists($document->path);

    // Another user cannot download the KYC document.
    $stranger = courseTestUser('customer');
    $this->actingAs($stranger)->get('/courses/instructor/apply/documents/'.$document->id.'/download')->assertForbidden();
    // Admin can, and it is audit-logged.
    $this->actingAs($admin)->get('/courses/instructor/apply/documents/'.$document->id.'/download')->assertOk();
    expect(AuditLog::query()->where('action', 'courses.kyc_document_viewed')->exists())->toBeTrue();

    $this->actingAs($applicant)->postJson('/courses/instructor/apply/submit')->assertOk()
        ->assertJsonPath('data.instructor.status', 'submitted');
    // Locked while submitted.
    $this->actingAs($applicant)->putJson('/courses/instructor/apply', ['headline' => 'Changed'])->assertStatus(422);

    $this->actingAs($admin)->postJson('/admin/courses/instructors/'.$instructor->id.'/review', ['action' => 'start_review'])
        ->assertOk()->assertJsonPath('data.instructor.status', 'under_review');
    $this->actingAs($admin)->postJson('/admin/courses/instructors/'.$instructor->id.'/review', ['action' => 'needs_correction'])
        ->assertStatus(422); // reason required
    $this->actingAs($admin)->postJson('/admin/courses/instructors/'.$instructor->id.'/review', [
        'action' => 'needs_correction', 'reason' => 'Clearer ID please',
    ])->assertOk()->assertJsonPath('data.instructor.status', 'needs_correction');

    $this->actingAs($applicant)->postJson('/courses/instructor/apply/submit')->assertOk();
    $this->actingAs($admin)->postJson('/admin/courses/instructors/'.$instructor->id.'/review', ['action' => 'approve'])
        ->assertOk()->assertJsonPath('data.instructor.status', 'approved');
    expect($applicant->fresh()->hasPermission('courses.instructor.operate'))->toBeTrue()
        ->and(AuditLog::query()->where('action', 'courses.instructor_approve')->exists())->toBeTrue();

    // Suspension removes the role; reactivation restores it.
    $this->actingAs($admin)->postJson('/admin/courses/instructors/'.$instructor->id.'/review', [
        'action' => 'suspend', 'reason' => 'Policy review',
    ])->assertOk();
    expect($applicant->fresh()->hasPermission('courses.instructor.operate'))->toBeFalse();
    $this->actingAs($admin)->postJson('/admin/courses/instructors/'.$instructor->id.'/review', ['action' => 'reactivate'])->assertOk();
    expect($applicant->fresh()->hasPermission('courses.instructor.operate'))->toBeTrue();
    Notification::assertSentTo($applicant, CourseNotification::class);
});

test('course review workflow with audit events and published-edit re-review policy', function () {
    $admin = courseTestUser('admin');
    $instructor = courseTestInstructor();
    $category = CourseCategory::query()->firstOrFail();

    $course = $this->actingAs($instructor->user)->postJson('/courses/instructor/courses', [
        'category_id' => $category->id, 'title_en' => 'Workflow Course',
        'description_en' => 'Desc', 'price_paisa' => 50000,
    ])->assertCreated()->json('data.course');
    $courseId = $course['id'];

    // Cannot submit without curriculum.
    $this->actingAs($instructor->user)->postJson("/courses/instructor/courses/{$courseId}/transition", ['action' => 'submit'])
        ->assertStatus(422);

    $section = $this->actingAs($instructor->user)->postJson("/courses/instructor/courses/{$courseId}/sections", [
        'title_en' => 'Module 1',
    ])->assertCreated()->json('data.section');
    $this->actingAs($instructor->user)->postJson("/courses/instructor/courses/{$courseId}/lessons", [
        'section_id' => $section['id'], 'title_en' => 'Intro', 'type' => 'text', 'content_en' => 'Hello',
    ])->assertCreated();

    $this->actingAs($instructor->user)->postJson("/courses/instructor/courses/{$courseId}/transition", ['action' => 'submit'])
        ->assertOk()->assertJsonPath('data.course.status', 'submitted');
    // Editing locked under review.
    $this->actingAs($instructor->user)->putJson("/courses/instructor/courses/{$courseId}", ['title_en' => 'Sneaky'])
        ->assertStatus(422);
    // Instructor cannot approve own course; admin changes_requested needs reason.
    $this->actingAs($admin)->postJson("/admin/courses/courses/{$courseId}/review", ['action' => 'changes_requested'])
        ->assertStatus(422);
    $this->actingAs($admin)->postJson("/admin/courses/courses/{$courseId}/review", [
        'action' => 'changes_requested', 'reason' => 'Add outcomes',
    ])->assertOk()->assertJsonPath('data.course.status', 'changes_requested');

    $this->actingAs($instructor->user)->putJson("/courses/instructor/courses/{$courseId}", ['outcomes_en' => 'Outcomes'])
        ->assertOk();
    $this->actingAs($instructor->user)->postJson("/courses/instructor/courses/{$courseId}/transition", ['action' => 'submit'])->assertOk();
    $this->actingAs($admin)->postJson("/admin/courses/courses/{$courseId}/review", ['action' => 'start_review'])
        ->assertOk()->assertJsonPath('data.course.status', 'under_review');
    $this->actingAs($admin)->postJson("/admin/courses/courses/{$courseId}/review", ['action' => 'approve'])
        ->assertOk()->assertJsonPath('data.course.status', 'approved');
    $this->actingAs($instructor->user)->postJson("/courses/instructor/courses/{$courseId}/transition", ['action' => 'publish'])
        ->assertOk()->assertJsonPath('data.course.status', 'published');

    $slug = Course::query()->findOrFail($courseId)->slug;
    $this->get('/courses/'.$slug)->assertOk();

    // Editing a published course sends it back to submitted (re-review).
    $this->actingAs($instructor->user)->putJson("/courses/instructor/courses/{$courseId}", ['price_paisa' => 60000])
        ->assertOk()->assertJsonPath('data.course.status', 'submitted');
    $this->get('/courses/'.$slug)->assertNotFound();
    expect(AuditLog::query()->where('action', 'courses.course_edit_re_review')->exists())->toBeTrue()
        ->and(Course::query()->findOrFail($courseId)->events()->count())->toBeGreaterThanOrEqual(6);
});

test('external video URL whitelist for lessons and trailer', function () {
    $instructor = courseTestInstructor();
    $course = courseTestCourse($instructor, ['status' => 'draft']);
    $section = $course->sections->first();

    foreach ([
        'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        'https://youtu.be/dQw4w9WgXcQ',
        'https://vimeo.com/123456789',
    ] as $url) {
        $this->actingAs($instructor->user)->postJson("/courses/instructor/courses/{$course->id}/lessons", [
            'section_id' => $section->id, 'title_en' => 'External', 'type' => 'video_external', 'external_url' => $url,
        ])->assertCreated();
    }
    foreach ([
        'https://evil.example.com/watch?v=dQw4w9WgXcQ',
        'http://www.youtube.com/watch?v=dQw4w9WgXcQ',
        'https://www.youtube.com/watch?v=',
        'javascript:alert(1)',
    ] as $url) {
        $this->actingAs($instructor->user)->postJson("/courses/instructor/courses/{$course->id}/lessons", [
            'section_id' => $section->id, 'title_en' => 'Bad', 'type' => 'video_external', 'external_url' => $url,
        ])->assertStatus(422);
    }
});

test('paid enrollment charges wallet, snapshots commission, credits instructor pending, idempotent', function () {
    courseSetSetting('courses.commission_percent', 30);
    $instructor = courseTestInstructor();
    $course = courseTestCourse($instructor, ['price_paisa' => 100000]); // NPR 1,000
    $student = courseTestUser('customer', 200000);

    $enrollment = $this->actingAs($student)->postJson('/courses/'.$course->slug.'/enroll', [
        'idempotency_key' => 'enroll-key-1', 'price_paisa' => 1, // client price ignored
    ])->assertCreated()->json('data.enrollment');

    expect($enrollment['price_paisa'])->toBe(100000)
        ->and($enrollment['status'])->toBe('active');

    $row = CourseEnrollment::query()->where('uuid', $enrollment['uuid'])->firstOrFail();
    expect($row->commission_percent_bps)->toBe(3000)
        ->and($row->commission_scope)->toBe('global')
        ->and($row->commission_paisa)->toBe(30000)
        ->and($row->instructor_net_paisa)->toBe(70000)
        ->and($row->earning_id)->not->toBeNull();

    $wallets = app(WalletService::class);
    expect($wallets->customerWallet($student)->available_paisa)->toBe(100000)
        ->and($wallets->earningsWallet($instructor->user)->pending_paisa)->toBe(70000);
    $earning = AstrologerEarning::query()->findOrFail($row->earning_id);
    expect($earning->service)->toBe('courses')->and($earning->status)->toBe('pending')
        ->and(courseLedgerBalanced())->toBeTrue();

    // Idempotent: same key and plain re-enroll never double-charge.
    $this->actingAs($student)->postJson('/courses/'.$course->slug.'/enroll', ['idempotency_key' => 'enroll-key-1'])
        ->assertCreated()->assertJsonPath('data.enrollment.uuid', $enrollment['uuid']);
    $this->actingAs($student)->postJson('/courses/'.$course->slug.'/enroll')->assertCreated();
    expect($wallets->customerWallet($student->fresh())->available_paisa)->toBe(100000)
        ->and(CourseEnrollment::query()->where('user_id', $student->id)->count())->toBe(1);

    // Commission snapshot survives later settings change.
    courseSetSetting('courses.commission_percent', 10);
    expect($row->fresh()->commission_paisa)->toBe(30000);
});

test('instructor and category commission overrides resolve in order', function () {
    $instructor = courseTestInstructor(['commission_percent_bps' => 1000]);
    $course = courseTestCourse($instructor, ['price_paisa' => 100000]);
    $course->category->update(['commission_percent_bps' => 2000]);
    $student = courseTestUser('customer', 200000);
    $this->actingAs($student)->postJson('/courses/'.$course->slug.'/enroll')->assertCreated();
    $row = CourseEnrollment::query()->where('user_id', $student->id)->firstOrFail();
    expect($row->commission_scope)->toBe('instructor')->and($row->commission_paisa)->toBe(10000);

    $instructor2 = courseTestInstructor();
    $course2 = courseTestCourse($instructor2, ['price_paisa' => 100000, 'category_id' => $course->category_id]);
    $student2 = courseTestUser('customer', 200000);
    $this->actingAs($student2)->postJson('/courses/'.$course2->slug.'/enroll')->assertCreated();
    $row2 = CourseEnrollment::query()->where('user_id', $student2->id)->firstOrFail();
    expect($row2->commission_scope)->toBe('category')->and($row2->commission_paisa)->toBe(20000);
});

test('free enrollment needs no wallet funds; insufficient balance blocks paid enrollment', function () {
    $instructor = courseTestInstructor();
    $free = courseTestCourse($instructor, ['price_paisa' => 0]);
    $broke = courseTestUser('customer', 0);
    $this->actingAs($broke)->postJson('/courses/'.$free->slug.'/enroll')->assertCreated()
        ->assertJsonPath('data.enrollment.price_paisa', 0);

    $paid = courseTestCourse($instructor, ['price_paisa' => 100000]);
    $this->actingAs($broke)->postJson('/courses/'.$paid->slug.'/enroll')->assertStatus(422)
        ->assertJsonPath('error.code', 'insufficient_funds');
    expect(CourseEnrollment::query()->where('user_id', $broke->id)->where('course_id', $paid->id)->exists())->toBeFalse()
        ->and(courseLedgerBalanced())->toBeTrue();
});

test('lesson access IDOR: non-enrolled blocked, preview ok, signed URL expiry and range streaming', function () {
    Storage::fake('local');
    $instructor = courseTestInstructor();
    $course = courseTestCourse($instructor);
    $section = $course->sections->first();
    $video = $section->lessons()->create([
        'course_id' => $course->id, 'title_en' => 'Video lesson', 'type' => 'video_upload', 'sort_order' => 50,
    ]);
    Storage::disk('local')->put('courses/lessons/test.mp4', str_repeat('A', 1000));
    $video->update(['file_disk' => 'local', 'file_path' => 'courses/lessons/test.mp4', 'file_mime' => 'video/mp4', 'file_original_name' => 'test.mp4']);
    $locked = $course->lessons()->where('title_en', 'Deep lesson')->firstOrFail();
    $preview = $course->lessons()->where('title_en', 'Welcome')->firstOrFail();

    $outsider = courseTestUser('customer', 200000);
    Sanctum::actingAs($outsider);
    $this->getJson('/api/v1/courses/lessons/'.$locked->id)->assertForbidden();
    $this->getJson('/api/v1/courses/lessons/'.$preview->id)->assertOk()
        ->assertJsonPath('data.lesson.content', 'Preview content');
    $this->postJson('/api/v1/courses/lessons/'.$locked->id.'/progress', ['completed' => true])->assertForbidden();

    // Signed URL without enrollment is still blocked by access re-check.
    $signed = URL::temporarySignedRoute('courses.lessons.file', now()->addMinutes(60), ['lesson' => $video->id]);
    $this->actingAs($outsider)->get($signed)->assertForbidden();
    // Unsigned / expired URLs are rejected by signature middleware.
    $this->actingAs($outsider)->get('/courses/lessons/'.$video->id.'/file')->assertForbidden();
    $expired = URL::temporarySignedRoute('courses.lessons.file', now()->subMinute(), ['lesson' => $video->id]);
    $this->actingAs($outsider)->get($expired)->assertForbidden();

    // Enrolled student streams with range support.
    $student = courseTestUser('customer', 200000);
    $this->actingAs($student)->postJson('/courses/'.$course->slug.'/enroll')->assertCreated();
    $response = $this->actingAs($student)->get($signed, ['Range' => 'bytes=100-199']);
    $response->assertStatus(206)->assertHeader('Content-Range', 'bytes 100-199/1000')
        ->assertHeader('Accept-Ranges', 'bytes');
    expect(strlen($response->streamedContent()))->toBe(100);
    $full = $this->actingAs($student)->get($signed);
    $full->assertOk();
    expect(strlen($full->streamedContent()))->toBe(1000);
});

test('progress persistence and completion percent', function () {
    $instructor = courseTestInstructor();
    $course = courseTestCourse($instructor, ['price_paisa' => 0]);
    $student = courseTestUser('customer');
    $this->actingAs($student)->postJson('/courses/'.$course->slug.'/enroll')->assertCreated();
    $lessons = $course->lessons()->orderBy('sort_order')->get();

    // 4 lessons: completing the 2 text lessons = 50%.
    foreach ($lessons->where('type', 'text') as $lesson) {
        $this->actingAs($student)->postJson('/courses/lessons/'.$lesson->id.'/progress', ['completed' => true])->assertOk();
    }
    $enrollment = CourseEnrollment::query()->where('user_id', $student->id)->firstOrFail();
    expect($enrollment->progress_percent)->toBe(50)->and($enrollment->status)->toBe('active');

    // Quiz/assignment cannot be fake-completed via progress endpoint.
    $quizLesson = $lessons->firstWhere('type', 'quiz');
    $this->actingAs($student)->postJson('/courses/lessons/'.$quizLesson->id.'/progress', ['completed' => true])->assertOk();
    expect($enrollment->fresh()->progress_percent)->toBe(50);

    $this->actingAs($student)->get('/courses/my-learning')->assertOk()
        ->assertInertia(fn ($page) => $page->component('Courses/MyLearning')
            ->where('enrollments.0.progress_percent', 50));
});

test('quiz scoring server-side, answer secrecy, retake limits', function () {
    $instructor = courseTestInstructor();
    $course = courseTestCourse($instructor, ['price_paisa' => 0]);
    $student = courseTestUser('customer');
    $this->actingAs($student)->postJson('/courses/'.$course->slug.'/enroll')->assertCreated();
    $quizLesson = $course->lessons()->where('type', 'quiz')->with('quiz.questions.options')->firstOrFail();
    $questions = $quizLesson->quiz->questions;

    // Learn payload never exposes correct answers.
    Sanctum::actingAs($student);
    $learn = $this->getJson('/api/v1/courses/learn/'.$course->slug)->assertOk();
    expect($learn->getContent())->not->toContain('is_correct');

    $correct = $questions->mapWithKeys(fn ($q) => [$q->id => [$q->options->firstWhere('is_correct', true)->id]])->all();
    $wrong = $questions->mapWithKeys(fn ($q) => [$q->id => [$q->options->firstWhere('is_correct', false)->id]])->all();

    // One correct of two = 50% = pass mark.
    $half = [$questions[0]->id => $correct[$questions[0]->id], $questions[1]->id => $wrong[$questions[1]->id]];
    $attempt = $this->postJson('/api/v1/courses/lessons/'.$quizLesson->id.'/quiz-attempt', ['answers' => $half])
        ->assertCreated()->json('data.attempt');
    expect($attempt['score_percent'])->toBe(50)->and($attempt['passed'])->toBeTrue()
        ->and($attempt['results'])->toHaveCount(2); // answers revealed after submit (quiz allows)

    // Second attempt allowed (max 2), third blocked.
    $this->postJson('/api/v1/courses/lessons/'.$quizLesson->id.'/quiz-attempt', ['answers' => $wrong])
        ->assertCreated()->assertJsonPath('data.attempt.score_percent', 0)
        ->assertJsonPath('data.attempt.passed', false);
    $this->postJson('/api/v1/courses/lessons/'.$quizLesson->id.'/quiz-attempt', ['answers' => $correct])
        ->assertStatus(422)->assertJsonPath('error.code', 'courses_quiz_attempts_exhausted');

    // Passing completed the quiz lesson: 1 of 4 lessons = 25%.
    $enrollment = CourseEnrollment::query()->where('user_id', $student->id)->firstOrFail();
    expect($enrollment->progress_percent)->toBe(25);
});

test('assignment submission and instructor grading with IDOR protection', function () {
    Storage::fake('local');
    $instructor = courseTestInstructor();
    $otherInstructor = courseTestInstructor();
    $course = courseTestCourse($instructor, ['price_paisa' => 0]);
    $student = courseTestUser('customer');
    $this->actingAs($student)->postJson('/courses/'.$course->slug.'/enroll')->assertCreated();
    $lesson = $course->lessons()->where('type', 'assignment')->firstOrFail();

    $submission = $this->actingAs($student)->postJson('/courses/lessons/'.$lesson->id.'/assignment', [
        'content' => 'My chart analysis',
        'file' => UploadedFile::fake()->create('chart.pdf', 50, 'application/pdf'),
    ])->assertCreated()->json('data.submission');

    // Other instructor cannot grade.
    $this->actingAs($otherInstructor->user)->postJson('/courses/instructor/submissions/'.$submission['uuid'].'/grade', [
        'status' => 'graded', 'score' => 90,
    ])->assertForbidden();

    $this->actingAs($instructor->user)->postJson('/courses/instructor/submissions/'.$submission['uuid'].'/grade', [
        'status' => 'graded', 'score' => 85, 'feedback' => 'Good work',
    ])->assertOk()->assertJsonPath('data.submission.score', 85)
        ->assertJsonPath('data.submission.feedback', 'Good work');

    $enrollment = CourseEnrollment::query()->where('user_id', $student->id)->firstOrFail();
    expect($enrollment->progress_percent)->toBe(25); // assignment lesson completed
});

test('certificate eligibility, branded PDF, public verification', function () {
    $instructor = courseTestInstructor();
    $course = courseTestCourse($instructor, ['price_paisa' => 0]);
    $student = courseTestUser('customer');
    $this->actingAs($student)->postJson('/courses/'.$course->slug.'/enroll')->assertCreated();
    $lessons = $course->lessons()->with('quiz.questions.options')->orderBy('sort_order')->get();

    // Not eligible before completion.
    $this->actingAs($student)->get('/courses/learn/'.$course->slug)->assertOk()
        ->assertInertia(fn ($page) => $page->where('certificate', null)->where('certificate_eligible', false));
    expect(CourseCertificate::query()->count())->toBe(0);

    foreach ($lessons->where('type', 'text') as $lesson) {
        $this->actingAs($student)->postJson('/courses/lessons/'.$lesson->id.'/progress', ['completed' => true])->assertOk();
    }
    $quizLesson = $lessons->firstWhere('type', 'quiz');
    $correct = $quizLesson->quiz->questions
        ->mapWithKeys(fn ($q) => [$q->id => [$q->options->firstWhere('is_correct', true)->id]])->all();
    $this->actingAs($student)->postJson('/courses/lessons/'.$quizLesson->id.'/quiz-attempt', ['answers' => $correct])->assertCreated();
    $assignment = $lessons->firstWhere('type', 'assignment');
    $submission = $this->actingAs($student)->postJson('/courses/lessons/'.$assignment->id.'/assignment', ['content' => 'Done'])
        ->assertCreated()->json('data.submission');
    $this->actingAs($instructor->user)->postJson('/courses/instructor/submissions/'.$submission['uuid'].'/grade', [
        'status' => 'graded', 'score' => 100,
    ])->assertOk();

    $enrollment = CourseEnrollment::query()->where('user_id', $student->id)->firstOrFail();
    expect($enrollment->progress_percent)->toBe(100)->and($enrollment->status)->toBe('completed');

    $certificate = CourseCertificate::query()->where('enrollment_id', $enrollment->id)->firstOrFail();
    expect($certificate->verification_code)->toStartWith('AA-CERT-')
        ->and($certificate->student_name)->toBe($student->name);

    $pdf = $this->actingAs($student)->get('/courses/certificates/'.$certificate->uuid.'/pdf')
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(str_starts_with($pdf->getContent(), '%PDF'))->toBeTrue()
        ->and($pdf->getContent())->toContain($certificate->verification_code);

    // Other users cannot download it; public verify works by code.
    $stranger = courseTestUser('customer');
    $this->actingAs($stranger)->get('/courses/certificates/'.$certificate->uuid.'/pdf')->assertNotFound();
    $this->get('/courses/certificates/verify/'.$certificate->verification_code)->assertOk()
        ->assertInertia(fn ($page) => $page->component('Courses/VerifyCertificate')
            ->where('certificate.verification_code', $certificate->verification_code));
    $this->getJson('/api/v1/courses/certificates/verify/'.$certificate->verification_code)->assertOk()
        ->assertJsonPath('data.valid', true);
    $this->getJson('/api/v1/courses/certificates/verify/AA-CERT-NOPE')->assertNotFound();
});

test('reviews only for enrolled students, one per user, editable, moderated', function () {
    $admin = courseTestUser('admin');
    $instructor = courseTestInstructor();
    $course = courseTestCourse($instructor, ['price_paisa' => 0]);
    $outsider = courseTestUser('customer');
    $this->actingAs($outsider)->postJson('/courses/'.$course->slug.'/review', ['rating' => 5])->assertForbidden();

    $student = courseTestUser('customer');
    $this->actingAs($student)->postJson('/courses/'.$course->slug.'/enroll')->assertCreated();
    $this->actingAs($student)->postJson('/courses/'.$course->slug.'/review', ['rating' => 4, 'body' => 'Good'])
        ->assertCreated();
    $this->actingAs($student)->postJson('/courses/'.$course->slug.'/review', ['rating' => 5, 'body' => 'Great'])
        ->assertCreated();
    expect($course->reviews()->count())->toBe(1)
        ->and($course->reviews()->first()->rating)->toBe(5);

    $review = $course->reviews()->firstOrFail();
    $this->actingAs($admin)->postJson('/admin/courses/reviews/'.$review->id.'/moderate', ['status' => 'hidden'])->assertOk();
    $this->get('/courses/'.$course->slug)->assertOk()
        ->assertInertia(fn ($page) => $page->has('course.reviews', 0));
});

test('student refund within policy reverses ledger, revokes enrollment, claws back earnings', function () {
    $instructor = courseTestInstructor();
    $course = courseTestCourse($instructor, ['price_paisa' => 100000]);
    $student = courseTestUser('customer', 200000);
    $enrollment = $this->actingAs($student)->postJson('/courses/'.$course->slug.'/enroll')
        ->assertCreated()->json('data.enrollment');

    $refund = $this->actingAs($student)->postJson('/courses/enrollments/'.$enrollment['uuid'].'/refund', [
        'reason' => 'Changed mind',
    ])->assertOk()->json('data.refund');
    expect($refund['amount_paisa'])->toBe(100000);

    $row = CourseEnrollment::query()->where('uuid', $enrollment['uuid'])->firstOrFail();
    expect($row->status)->toBe('refunded');
    $wallets = app(WalletService::class);
    expect($wallets->customerWallet($student->fresh())->available_paisa)->toBe(200000)
        ->and($wallets->earningsWallet($instructor->user)->pending_paisa)->toBe(0)
        ->and(AstrologerEarning::query()->findOrFail($row->earning_id)->status)->toBe('refunded')
        ->and(courseLedgerBalanced())->toBeTrue();

    // Access revoked; duplicate refund idempotent.
    Sanctum::actingAs($student);
    $locked = $course->lessons()->where('title_en', 'Deep lesson')->firstOrFail();
    $this->getJson('/api/v1/courses/lessons/'.$locked->id)->assertForbidden();
    $this->actingAs($student)->postJson('/courses/enrollments/'.$enrollment['uuid'].'/refund')
        ->assertOk()->assertJsonPath('data.refund.uuid', $refund['uuid']);
    expect($wallets->customerWallet($student->fresh())->available_paisa)->toBe(200000);
});

test('refund policy window and progress limit block self-refund; admin refund overrides', function () {
    courseSetSetting('courses.refund_window_days', 7);
    courseSetSetting('courses.refund_max_progress_percent', 20);
    $admin = courseTestUser('admin');
    $instructor = courseTestInstructor();
    $course = courseTestCourse($instructor, ['price_paisa' => 100000]);
    $student = courseTestUser('customer', 200000);
    $enrollment = $this->actingAs($student)->postJson('/courses/'.$course->slug.'/enroll')
        ->assertCreated()->json('data.enrollment');

    // Progress 25% > 20% limit blocks self-refund.
    $lesson = $course->lessons()->where('title_en', 'Welcome')->firstOrFail();
    $this->actingAs($student)->postJson('/courses/lessons/'.$lesson->id.'/progress', ['completed' => true])->assertOk();
    $this->actingAs($student)->postJson('/courses/enrollments/'.$enrollment['uuid'].'/refund')
        ->assertStatus(422)->assertJsonPath('error.code', 'courses_refund_progress_exceeded');

    // Admin refund overrides policy and claws back.
    $this->actingAs($admin)->postJson('/admin/courses/enrollments/'.$enrollment['uuid'].'/refund', ['reason' => 'Goodwill'])
        ->assertOk()->assertJsonPath('data.refund.amount_paisa', 100000);
    expect(CourseEnrollment::query()->where('uuid', $enrollment['uuid'])->firstOrFail()->status)->toBe('refunded')
        ->and(courseLedgerBalanced())->toBeTrue();

    // Expired window blocks self-refund.
    $student2 = courseTestUser('customer', 200000);
    $enrollment2 = $this->actingAs($student2)->postJson('/courses/'.$course->slug.'/enroll')
        ->assertCreated()->json('data.enrollment');
    CourseEnrollment::query()->where('uuid', $enrollment2['uuid'])
        ->update(['enrolled_at' => now()->subDays(8)]);
    $this->actingAs($student2)->postJson('/courses/enrollments/'.$enrollment2['uuid'].'/refund')
        ->assertStatus(422)->assertJsonPath('error.code', 'courses_refund_window_expired');
});

test('instructor permissions and IDOR on courses, sections, lessons', function () {
    $instructor = courseTestInstructor();
    $other = courseTestInstructor();
    $course = courseTestCourse($instructor, ['status' => 'draft']);
    $section = $course->sections->first();
    $lesson = $course->lessons()->firstOrFail();
    $customer = courseTestUser('customer');

    // Customer has no instructor operate permission.
    $this->actingAs($customer)->get('/courses/instructor')->assertForbidden();
    $this->actingAs($customer)->postJson('/courses/instructor/courses', [
        'category_id' => $course->category_id, 'title_en' => 'Nope',
    ])->assertForbidden();
    // Other instructor cannot touch this course/curriculum.
    $this->actingAs($other->user)->putJson('/courses/instructor/courses/'.$course->id, ['title_en' => 'Hijack'])
        ->assertForbidden();
    $this->actingAs($other->user)->postJson('/courses/instructor/courses/'.$course->id.'/sections', ['title_en' => 'Hijack'])
        ->assertForbidden();
    $this->actingAs($other->user)->putJson('/courses/instructor/sections/'.$section->id, ['title_en' => 'Hijack'])
        ->assertForbidden();
    $this->actingAs($other->user)->deleteJson('/courses/instructor/lessons/'.$lesson->id)->assertForbidden();
    $this->actingAs($other->user)->postJson('/courses/instructor/courses/'.$course->id.'/transition', ['action' => 'submit'])
        ->assertForbidden();

    // Admin surfaces are permission-guarded.
    $this->actingAs($customer)->get('/admin/courses')->assertForbidden();
    $this->actingAs($customer)->get('/admin/courses/instructors')->assertForbidden();
    Sanctum::actingAs($customer);
    $this->getJson('/api/v1/admin/courses/reports')->assertForbidden();
    $this->getJson('/api/v1/courses/instructor/dashboard')->assertForbidden();
});

test('API v1 parity: catalog, enroll, learn, quiz, certificate, instructor, admin', function () {
    $admin = courseTestUser('admin');
    $instructor = courseTestInstructor();
    $course = courseTestCourse($instructor, ['price_paisa' => 0]);
    $student = courseTestUser('customer');

    $this->getJson('/api/v1/courses/categories')->assertOk()->assertJsonPath('success', true);
    $this->getJson('/api/v1/courses')->assertOk()->assertJsonCount(1, 'data.courses');
    $this->getJson('/api/v1/courses/'.$course->slug)->assertOk()
        ->assertJsonPath('data.course.slug', $course->slug);

    Sanctum::actingAs($student);
    $this->postJson('/api/v1/courses/'.$course->slug.'/enroll')->assertCreated();
    $this->getJson('/api/v1/courses/my-learning')->assertOk()->assertJsonCount(1, 'data.enrollments');
    $this->getJson('/api/v1/courses/learn/'.$course->slug)->assertOk()
        ->assertJsonPath('data.enrollment.progress_percent', 0);
    $quizLesson = $course->lessons()->where('type', 'quiz')->with('quiz.questions.options')->firstOrFail();
    $correct = $quizLesson->quiz->questions
        ->mapWithKeys(fn ($q) => [$q->id => [$q->options->firstWhere('is_correct', true)->id]])->all();
    $this->postJson('/api/v1/courses/lessons/'.$quizLesson->id.'/quiz-attempt', ['answers' => $correct])
        ->assertCreated()->assertJsonPath('data.attempt.passed', true);

    Sanctum::actingAs($instructor->user);
    $this->getJson('/api/v1/courses/instructor/dashboard')->assertOk()
        ->assertJsonCount(1, 'data.courses');
    $this->getJson('/api/v1/courses/instructor/application')->assertOk()
        ->assertJsonPath('data.instructor.status', 'approved');

    Sanctum::actingAs($admin);
    $this->getJson('/api/v1/admin/courses/reports')->assertOk()
        ->assertJsonPath('data.reports.courses_published', 1);
    $this->getJson('/api/v1/admin/courses/instructors')->assertOk();
    $this->getJson('/api/v1/admin/courses/courses')->assertOk()->assertJsonCount(1, 'data.courses');
    $this->getJson('/api/v1/admin/courses/enrollments')->assertOk()->assertJsonCount(1, 'data.enrollments');
    $this->getJson('/api/v1/admin/courses/settings')->assertOk()
        ->assertJsonPath('data.settings.commission_percent', 30);
    $this->putJson('/api/v1/admin/courses/settings', ['commission_percent' => 25])->assertOk()
        ->assertJsonPath('data.settings.commission_percent', 25);
});

test('instructor dashboard earnings and payout reuse Finance withdrawal pipeline', function () {
    $instructor = courseTestInstructor();
    $course = courseTestCourse($instructor, ['price_paisa' => 100000]);
    $student = courseTestUser('customer', 200000);
    $this->actingAs($student)->postJson('/courses/'.$course->slug.'/enroll')->assertCreated();

    // Settle the pending earning, then withdraw through Finance.
    AstrologerEarning::query()->where('service', 'courses')->update(['available_at' => now()->subDay()]);
    app(WalletService::class)->settleDueEarnings();
    $wallet = app(WalletService::class)->earningsWallet($instructor->user);
    expect($wallet->available_paisa)->toBe(70000)->and($wallet->pending_paisa)->toBe(0);

    $this->actingAs($instructor->user)->postJson('/courses/instructor/payout-methods', [
        'type' => 'bank', 'account_name' => 'Guru', 'account_number' => '1234567890', 'is_default' => true,
    ])->assertCreated();
    $this->actingAs($instructor->user)->postJson('/courses/instructor/withdraw', [
        'amount_paisa' => 60000, 'idempotency_key' => 'courses-wd-1',
    ])->assertCreated()->assertJsonPath('data.withdrawal.status', 'pending');
    expect(app(WalletService::class)->earningsWallet($instructor->user->fresh())->reserved_paisa)->toBe(60000)
        ->and(courseLedgerBalanced())->toBeTrue();
});

test('notifications are sent in-app for enrollment and refund', function () {
    Notification::fake();
    $instructor = courseTestInstructor();
    $course = courseTestCourse($instructor, ['price_paisa' => 0]);
    $student = courseTestUser('customer');
    $enrollment = $this->actingAs($student)->postJson('/courses/'.$course->slug.'/enroll')
        ->assertCreated()->json('data.enrollment');
    Notification::assertSentTo($student, CourseNotification::class);
    Notification::assertSentTo($instructor->user, CourseNotification::class);

    $this->actingAs($student)->postJson('/courses/enrollments/'.$enrollment['uuid'].'/refund')->assertOk();
    Notification::assertSentToTimes($student, CourseNotification::class, 2);
});
