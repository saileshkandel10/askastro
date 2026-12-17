<?php

namespace App\Modules\Courses\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Courses\Exceptions\CourseException;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseAssignmentSubmission;
use App\Modules\Courses\Models\CourseCertificate;
use App\Modules\Courses\Models\CourseEnrollment;
use App\Modules\Courses\Models\CourseInstructor;
use App\Modules\Courses\Models\CourseLesson;
use App\Modules\Courses\Models\CourseLessonProgress;
use App\Modules\Courses\Models\CourseQuizAttempt;
use App\Modules\Courses\Models\CourseRefund;
use App\Modules\Courses\Models\CourseReview;
use App\Modules\Courses\Notifications\CourseNotification;
use App\Modules\Finance\Exceptions\InsufficientFundsException;
use App\Modules\Finance\Models\AstrologerEarning;
use App\Modules\Finance\Models\Wallet;
use App\Modules\Finance\Services\CommissionService;
use App\Modules\Finance\Services\LedgerService;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Finance\Support\Money;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Enrollment (wallet ledger), learning progress, quizzes, assignments,
 * reviews, certificates and refunds.
 *
 * Paid enrollment is a single balanced journal: debit student wallet
 * (promo first when finance.promo_first), credit instructor pending
 * earnings (net) and platform commission (4000). Commission resolves
 * instructor override -> category override -> courses.commission_percent
 * setting and is snapshotted on the enrollment. Gateway payment happens
 * only by recharging the wallet first (Phase 3) — no simulated success.
 * Refunds reverse through WalletService::refundConsultation (pending ->
 * available clawback, shortfall to receivable 1300), revoke access and
 * revoke any certificate.
 */
class CourseLearningService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly SettingsService $settings,
        private readonly LedgerService $ledger,
        private readonly WalletService $wallets,
        private readonly CommissionService $commission,
    ) {}

    // ---- Enrollment -----------------------------------------------------------

    public function activeEnrollment(User $user, Course $course): ?CourseEnrollment
    {
        return CourseEnrollment::query()
            ->where('user_id', $user->id)->where('course_id', $course->id)
            ->whereIn('status', ['active', 'completed'])
            ->latest('id')->first();
    }

    public function enroll(User $student, Course $course, ?string $idempotencyKey = null, ?string $couponCode = null): CourseEnrollment
    {
        if (! (bool) $this->settings->get('courses.enabled', true)) {
            throw new CourseException('courses_disabled', __('app.courses.errors.disabled'), 503);
        }
        if ($course->status !== 'published' || ! $course->instructor?->isApproved()) {
            throw new CourseException('courses_not_found', __('app.courses.errors.not_found'), 404);
        }
        if ($course->instructor->user_id === $student->id) {
            throw new CourseException('courses_own_course', __('app.courses.errors.own_course'));
        }
        if ($idempotencyKey && $existing = CourseEnrollment::query()->where('idempotency_key', $idempotencyKey)->first()) {
            if ($existing->user_id !== $student->id) {
                throw new CourseException('courses_forbidden', __('app.courses.errors.forbidden'), 403);
            }

            return $existing;
        }
        if ($existing = $this->activeEnrollment($student, $course)) {
            return $existing; // idempotent re-enroll: never double-charge
        }

        $enrollment = DB::transaction(function () use ($student, $course, $idempotencyKey, $couponCode) {
            $lockedCourse = Course::query()->whereKey($course->id)->lockForUpdate()->firstOrFail();
            if ($lockedCourse->status !== 'published') {
                throw new CourseException('courses_not_found', __('app.courses.errors.not_found'), 404);
            }
            $existing = CourseEnrollment::query()
                ->where('user_id', $student->id)->where('course_id', $course->id)
                ->whereIn('status', ['active', 'completed'])->lockForUpdate()->first();
            if ($existing) {
                return $existing;
            }

            [$bps, $scope] = $this->resolveCommissionBps($lockedCourse);
            $gross = (int) $lockedCourse->price_paisa; // server-side price only
            // Phase 10: single discount source — coupon OR membership benefit (no stacking).
            $discount = 0; $coupon = null; $discountSource = null;
            if ($gross > 0 && $couponCode) {
                try {
                    $quote = app(\App\Modules\Marketing\Services\CouponEngine::class)
                        ->quote($couponCode, 'courses', $gross, $student, $lockedCourse->currency, lock: true);
                } catch (\App\Modules\Marketing\Exceptions\MarketingException $e) {
                    throw new CourseException($e->errorCode, $e->getMessage(), $e->status);
                }
                $coupon = $quote['coupon']; $discount = $quote['discount_paisa']; $discountSource = 'coupon';
            } elseif ($gross > 0 && \Illuminate\Support\Facades\Schema::hasTable('memberships')) {
                $pct = app(\App\Modules\Marketing\Services\MembershipService::class)->discountPercent($student, 'course');
                if ($pct > 0) { $discount = Money::percentBps($gross, $pct * 100); $discountSource = 'membership'; }
            }
            $price = max(0, $gross - $discount);
            $commission = $price > 0 ? Money::percentBps($price, $bps) : 0;
            $net = $price - $commission;

            $enrollment = CourseEnrollment::create([
                'uuid' => (string) Str::uuid(),
                'user_id' => $student->id,
                'course_id' => $lockedCourse->id,
                'instructor_id' => $lockedCourse->instructor_id,
                'status' => 'active',
                'price_paisa' => $price, 'gross_price_paisa' => $gross, 'discount_paisa' => $discount,
                'coupon_code' => $coupon?->code, 'discount_source' => $discountSource,
                'commission_percent_bps' => $bps,
                'commission_scope' => $scope,
                'commission_paisa' => $commission,
                'instructor_net_paisa' => $net,
                'currency' => $lockedCourse->currency,
                'progress_percent' => 0,
                'enrolled_at' => now(),
                'idempotency_key' => $idempotencyKey,
                'metadata' => ['course_slug' => $lockedCourse->slug, 'course_title' => $lockedCourse->title_en],
            ]);

            if ($price > 0) {
                $this->capturePayment($enrollment, $student, $lockedCourse);
            }
            if ($coupon && $discount > 0) {
                app(\App\Modules\Marketing\Services\CouponEngine::class)
                    ->redeem($coupon, $student, 'courses', CourseEnrollment::class, $enrollment->id, $discount, $gross);
            }

            return $enrollment;
        });

        if ($enrollment->price_paisa > 0 && \Illuminate\Support\Facades\Schema::hasTable('referrals')) {
            app(\App\Modules\Marketing\Services\ReferralService::class)
                ->qualify($student, 'first_paid', (int) $enrollment->price_paisa, 'course_enrollment:'.$enrollment->id);
        }
        $student->notify(new CourseNotification('enrolled', [
            'reference' => $enrollment->uuid, 'course' => $course->title_en,
            'amount' => number_format($enrollment->price_paisa / 100, 2),
        ], '/courses/my-learning'));
        $course->instructor?->user?->notify(new CourseNotification('new_enrollment', [
            'reference' => $enrollment->uuid, 'course' => $course->title_en,
            'amount' => number_format($enrollment->instructor_net_paisa / 100, 2),
        ], '/courses/instructor'));

        return $enrollment->fresh(['course.category', 'course.instructor']);
    }

    private function capturePayment(CourseEnrollment $enrollment, User $student, Course $course): void
    {
        $price = $enrollment->price_paisa;
        $wallet = $this->wallets->customerWallet($student, $enrollment->currency);
        $lockedWallet = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->firstOrFail();
        $promoFirst = (bool) $this->settings->get('finance.promo_first', true);
        $promoPart = $promoFirst ? min($lockedWallet->promo_paisa, $price) : 0;
        $availablePart = $price - $promoPart;
        if ($lockedWallet->available_paisa < $availablePart) {
            throw new InsufficientFundsException('available');
        }

        $lines = [];
        if ($availablePart > 0) {
            $lines[] = ['account' => '2000', 'wallet' => $lockedWallet, 'bucket' => 'available', 'debit' => $availablePart, 'memo' => 'Course enrollment '.$course->slug];
        }
        if ($promoPart > 0) {
            $lines[] = ['account' => '2020', 'wallet' => $lockedWallet, 'bucket' => 'promo', 'debit' => $promoPart, 'memo' => 'Course enrollment '.$course->slug];
        }
        $earningsWallet = null;
        if ($enrollment->instructor_net_paisa > 0) {
            $earningsWallet = $this->wallets->earningsWallet($course->instructor->user, $enrollment->currency);
            $lines[] = ['account' => '2010', 'wallet' => $earningsWallet, 'bucket' => 'pending', 'credit' => $enrollment->instructor_net_paisa, 'memo' => 'Instructor earnings (pending) '.$course->slug];
        }
        if ($enrollment->commission_paisa > 0) {
            $lines[] = ['account' => '4000', 'credit' => $enrollment->commission_paisa, 'memo' => 'Course commission '.$course->slug];
        }

        $entry = $this->ledger->post($lines, 'courses:enroll:'.$enrollment->uuid, $enrollment->currency, [
            'type' => 'course_enrollment',
            'description' => 'Course enrollment '.$course->slug,
            'reference_type' => CourseEnrollment::class,
            'reference_id' => $enrollment->id,
            'metadata' => [
                'course_slug' => $course->slug, 'price_paisa' => $price,
                'commission_paisa' => $enrollment->commission_paisa,
                'commission_percent_bps' => $enrollment->commission_percent_bps,
                'commission_scope' => $enrollment->commission_scope,
                'promo_paisa' => $promoPart, 'available_paisa' => $availablePart,
            ],
        ]);

        $earning = AstrologerEarning::query()->firstOrCreate(
            ['idempotency_key' => 'courses:earning:'.$enrollment->uuid],
            [
                'uuid' => (string) Str::uuid(),
                'astrologer_profile_id' => null,
                'wallet_id' => ($earningsWallet ?? $this->wallets->earningsWallet($course->instructor->user, $enrollment->currency))->id,
                'reference_type' => CourseEnrollment::class,
                'reference_id' => $enrollment->id,
                'service' => 'courses',
                'gross_paisa' => $price,
                'commission_paisa' => $enrollment->commission_paisa,
                'net_paisa' => $enrollment->instructor_net_paisa,
                'currency' => $enrollment->currency,
                'status' => 'pending',
                'available_at' => now()->addDays((int) $this->settings->get('courses.earning_settlement_days', 7)),
                'journal_entry_id' => $entry->id,
                'metadata' => ['course_slug' => $course->slug, 'enrollment_uuid' => $enrollment->uuid],
            ],
        );
        if ($earning->wasRecentlyCreated) {
            $this->commission->record([
                'rule' => null, 'scope' => 'courses_snapshot',
                'percent_bps' => $enrollment->commission_percent_bps,
                'commission_paisa' => $enrollment->commission_paisa,
                'net_paisa' => $enrollment->instructor_net_paisa,
                'snapshot' => [
                    'scope' => $enrollment->commission_scope, 'gross_paisa' => $price,
                    'commission_paisa' => $enrollment->commission_paisa,
                    'net_paisa' => $enrollment->instructor_net_paisa,
                    'course_slug' => $course->slug, 'enrollment_uuid' => $enrollment->uuid,
                ],
            ], $earning->id, null, 'courses', $enrollment->currency, $entry->id);
        }
        $enrollment->update(['earning_id' => $earning->id, 'journal_entry_id' => $entry->id]);
    }

    /** @return array{0:int,1:string} bps + scope (instructor > category > global) */
    public function resolveCommissionBps(Course $course): array
    {
        if ($course->instructor?->commission_percent_bps !== null) {
            return [(int) $course->instructor->commission_percent_bps, 'instructor'];
        }
        if ($course->category?->commission_percent_bps !== null) {
            return [(int) $course->category->commission_percent_bps, 'category'];
        }
        $percent = (float) $this->settings->get('courses.commission_percent', 30);

        return [(int) round($percent * 100), 'global'];
    }

    // ---- Refunds ----------------------------------------------------------------

    /**
     * Student refund inside the policy window (settings
     * courses.refund_window_days + courses.refund_max_progress_percent),
     * or admin refund with $force. Ledger reversal + enrollment revoke +
     * earnings clawback; idempotent.
     */
    public function refund(User $actor, CourseEnrollment $enrollment, ?string $reason = null, bool $force = false): CourseRefund
    {
        if ($existing = CourseRefund::query()->where('enrollment_id', $enrollment->id)->first()) {
            return $existing;
        }
        if (! $enrollment->isActive()) {
            throw new CourseException('courses_enrollment_not_active', __('app.courses.errors.enrollment_not_active'));
        }
        if (! $force) {
            $windowDays = (int) $this->settings->get('courses.refund_window_days', 7);
            $maxProgress = (int) $this->settings->get('courses.refund_max_progress_percent', 20);
            if ($enrollment->enrolled_at && $enrollment->enrolled_at->lt(now()->subDays($windowDays))) {
                throw new CourseException('courses_refund_window_expired', __('app.courses.errors.refund_window_expired'));
            }
            if ($enrollment->progress_percent > $maxProgress) {
                throw new CourseException('courses_refund_progress_exceeded', __('app.courses.errors.refund_progress_exceeded'));
            }
        }

        $refund = DB::transaction(function () use ($actor, $enrollment, $reason) {
            $locked = CourseEnrollment::query()->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
            if ($existing = CourseRefund::query()->where('enrollment_id', $locked->id)->lockForUpdate()->first()) {
                return $existing;
            }

            $breakdown = ['price_paisa' => $locked->price_paisa, 'commission_paisa' => $locked->commission_paisa];
            if ($locked->price_paisa > 0) {
                $result = $this->wallets->refundConsultation(
                    $locked->user,
                    $locked->instructor->user,
                    $locked->price_paisa,
                    $locked->commission_paisa,
                    'courses:refund:'.$locked->uuid,
                    CourseEnrollment::class,
                    $locked->id,
                    $actor,
                    $locked->currency,
                );
                $breakdown += [
                    'instructor_debited_paisa' => $result['astrologer_debited_paisa'],
                    'commission_reversed_paisa' => $result['commission_reversed_paisa'],
                    'receivable_paisa' => $result['receivable_paisa'],
                    'journal_entry_id' => $result['journal']->id,
                ];
            }

            $refund = CourseRefund::create([
                'uuid' => (string) Str::uuid(),
                'enrollment_id' => $locked->id,
                'amount_paisa' => $locked->price_paisa,
                'reason' => $reason,
                'breakdown' => $breakdown,
                'idempotency_key' => 'courses:refund:'.$locked->uuid,
                'created_by' => $actor->id,
            ]);
            $locked->update(['status' => 'refunded', 'refunded_at' => now(), 'refund_reason' => $reason]);
            $locked->certificate?->update(['revoked_at' => now()]);
            $this->audit->log('courses.enrollment_refunded', $locked, $breakdown + ['reason' => $reason], actor: $actor);

            return $refund;
        });

        $enrollment->user?->notify(new CourseNotification('refund_issued', [
            'reference' => $enrollment->uuid, 'course' => $enrollment->course?->title_en ?? '',
            'amount' => number_format($refund->amount_paisa / 100, 2), 'reason' => $reason ?? '',
        ], '/courses/my-learning'));
        $enrollment->instructor?->user?->notify(new CourseNotification('enrollment_refunded', [
            'reference' => $enrollment->uuid, 'course' => $enrollment->course?->title_en ?? '',
            'amount' => number_format($refund->amount_paisa / 100, 2), 'reason' => $reason ?? '',
        ], '/courses/instructor'));

        return $refund;
    }

    // ---- Lesson access + progress -------------------------------------------------

    /**
     * Preview lessons of a published course are public; everything else
     * needs an active enrollment (or course ownership / admin review).
     */
    public function canAccessLesson(?User $user, CourseLesson $lesson): bool
    {
        $course = $lesson->course;
        if ($lesson->is_preview && $course->status === 'published' && $course->instructor?->isApproved()) {
            return true;
        }
        if (! $user) {
            return false;
        }
        if ($course->instructor?->user_id === $user->id || $user->hasPermission('courses.catalog.manage')) {
            return true;
        }

        return $this->activeEnrollment($user, $course) !== null;
    }

    public function assertLessonAccess(?User $user, CourseLesson $lesson): void
    {
        if (! $this->canAccessLesson($user, $lesson)) {
            throw new CourseException('courses_lesson_locked', __('app.courses.errors.lesson_locked'), 403);
        }
    }

    public function recordProgress(User $student, CourseLesson $lesson, bool $completed, int $positionSeconds = 0): CourseEnrollment
    {
        $enrollment = $this->activeEnrollment($student, $lesson->course);
        if (! $enrollment) {
            throw new CourseException('courses_not_enrolled', __('app.courses.errors.not_enrolled'), 403);
        }
        // Quiz/assignment lessons complete through their own flows.
        if ($completed && in_array($lesson->type, ['quiz', 'assignment'], true)) {
            $completed = $this->isLessonCompleted($enrollment, $lesson);
        }

        $progress = CourseLessonProgress::query()->firstOrNew([
            'enrollment_id' => $enrollment->id, 'lesson_id' => $lesson->id,
        ]);
        $progress->fill([
            'user_id' => $student->id, 'course_id' => $lesson->course_id,
            'last_position_seconds' => max($progress->last_position_seconds ?? 0, $positionSeconds),
        ]);
        if ($completed && $progress->status !== 'completed') {
            $progress->status = 'completed';
            $progress->completed_at = now();
        } elseif (! $progress->exists) {
            $progress->status = 'in_progress';
        }
        $progress->save();
        $enrollment->update(['last_lesson_id' => $lesson->id]);

        return $this->recomputeProgress($enrollment->fresh());
    }

    public function isLessonCompleted(CourseEnrollment $enrollment, CourseLesson $lesson): bool
    {
        return CourseLessonProgress::query()
            ->where('enrollment_id', $enrollment->id)->where('lesson_id', $lesson->id)
            ->where('status', 'completed')->exists();
    }

    private function markLessonCompleted(CourseEnrollment $enrollment, CourseLesson $lesson): void
    {
        CourseLessonProgress::query()->updateOrCreate(
            ['enrollment_id' => $enrollment->id, 'lesson_id' => $lesson->id],
            [
                'user_id' => $enrollment->user_id, 'course_id' => $lesson->course_id,
                'status' => 'completed', 'completed_at' => now(),
            ],
        );
        $this->recomputeProgress($enrollment->fresh());
    }

    public function recomputeProgress(CourseEnrollment $enrollment): CourseEnrollment
    {
        $total = $enrollment->course->lessons()->count();
        $done = CourseLessonProgress::query()
            ->where('enrollment_id', $enrollment->id)->where('status', 'completed')
            ->whereIn('lesson_id', $enrollment->course->lessons()->pluck('id'))
            ->count();
        $percent = $total > 0 ? (int) floor($done * 100 / $total) : 0;
        $update = ['progress_percent' => $percent];
        if ($percent >= 100 && $enrollment->status === 'active') {
            $update['status'] = 'completed';
            $update['completed_at'] = now();
        }
        $enrollment->update($update);
        $enrollment->refresh();
        if ($enrollment->status === 'completed') {
            $this->maybeIssueCertificate($enrollment);
        }

        return $enrollment;
    }

    // ---- Quizzes --------------------------------------------------------------------

    /**
     * Score a quiz attempt server-side. Answers: {question_id: [option_id]}.
     * A question earns its points only on an exact match of the correct
     * option set. Correct answers are revealed after submission only when
     * the quiz allows it.
     */
    public function attemptQuiz(User $student, CourseLesson $lesson, array $answers): CourseQuizAttempt
    {
        $enrollment = $this->activeEnrollment($student, $lesson->course);
        if (! $enrollment) {
            throw new CourseException('courses_not_enrolled', __('app.courses.errors.not_enrolled'), 403);
        }
        $quiz = $lesson->quiz()->with('questions.options')->first();
        if (! $quiz || $lesson->type !== 'quiz') {
            throw new CourseException('courses_not_found', __('app.courses.errors.not_found'), 404);
        }

        return DB::transaction(function () use ($student, $lesson, $enrollment, $quiz, $answers) {
            $attemptCount = CourseQuizAttempt::query()
                ->where('enrollment_id', $enrollment->id)->where('quiz_id', $quiz->id)
                ->lockForUpdate()->count();
            if ($quiz->max_attempts !== null && $attemptCount >= $quiz->max_attempts) {
                throw new CourseException('courses_quiz_attempts_exhausted', __('app.courses.errors.quiz_attempts_exhausted'));
            }

            $earned = 0;
            $total = 0;
            $normalized = [];
            foreach ($quiz->questions as $question) {
                $total += $question->points;
                $selected = collect($answers[$question->id] ?? $answers[(string) $question->id] ?? [])
                    ->map(fn ($id) => (int) $id)
                    ->intersect($question->options->pluck('id'))
                    ->unique()->sort()->values();
                $normalized[(string) $question->id] = $selected->all();
                $correct = $question->options->where('is_correct', true)->pluck('id')->sort()->values();
                if ($selected->all() === $correct->all() && $correct->isNotEmpty()) {
                    $earned += $question->points;
                }
            }
            $percent = $total > 0 ? (int) floor($earned * 100 / $total) : 0;
            $passed = $percent >= $quiz->pass_percent;

            $attempt = CourseQuizAttempt::create([
                'uuid' => (string) Str::uuid(),
                'enrollment_id' => $enrollment->id,
                'quiz_id' => $quiz->id,
                'lesson_id' => $lesson->id,
                'user_id' => $student->id,
                'attempt_number' => $attemptCount + 1,
                'score_percent' => $percent,
                'points_earned' => $earned,
                'points_total' => $total,
                'passed' => $passed,
                'answers' => $normalized,
                'submitted_at' => now(),
            ]);

            if ($passed) {
                $this->markLessonCompleted($enrollment, $lesson);
            } else {
                CourseLessonProgress::query()->firstOrCreate(
                    ['enrollment_id' => $enrollment->id, 'lesson_id' => $lesson->id],
                    ['user_id' => $student->id, 'course_id' => $lesson->course_id, 'status' => 'in_progress'],
                );
            }

            return $attempt;
        });
    }

    // ---- Assignments ------------------------------------------------------------------

    public function submitAssignment(User $student, CourseLesson $lesson, ?string $content, ?UploadedFile $file = null): CourseAssignmentSubmission
    {
        $enrollment = $this->activeEnrollment($student, $lesson->course);
        if (! $enrollment) {
            throw new CourseException('courses_not_enrolled', __('app.courses.errors.not_enrolled'), 403);
        }
        if ($lesson->type !== 'assignment') {
            throw new CourseException('courses_not_found', __('app.courses.errors.not_found'), 404);
        }
        if (! $content && ! $file) {
            throw new CourseException('courses_assignment_empty', __('app.courses.errors.assignment_empty'));
        }

        $submission = CourseAssignmentSubmission::create([
            'uuid' => (string) Str::uuid(),
            'enrollment_id' => $enrollment->id,
            'lesson_id' => $lesson->id,
            'user_id' => $student->id,
            'content' => $content,
            'status' => 'submitted',
            'max_score' => $lesson->assignment_max_score,
        ]);
        if ($file) {
            $submission->update([
                'file_disk' => 'local', // private disk
                'file_path' => $file->store('courses/assignments/'.$lesson->course_id, 'local'),
                'file_original_name' => $file->getClientOriginalName(),
            ]);
        }
        CourseLessonProgress::query()->firstOrCreate(
            ['enrollment_id' => $enrollment->id, 'lesson_id' => $lesson->id],
            ['user_id' => $student->id, 'course_id' => $lesson->course_id, 'status' => 'in_progress'],
        );
        $lesson->course->instructor?->user?->notify(new CourseNotification('assignment_submitted', [
            'reference' => $submission->uuid, 'course' => $lesson->course->title_en,
        ], '/courses/instructor'));

        return $submission->fresh();
    }

    public function gradeAssignment(CourseInstructor $instructor, CourseAssignmentSubmission $submission, array $data): CourseAssignmentSubmission
    {
        $lesson = $submission->lesson;
        if ($lesson->course->instructor_id !== $instructor->id) {
            throw new CourseException('courses_forbidden', __('app.courses.errors.forbidden'), 403);
        }
        $status = $data['status'] ?? 'graded';
        $submission->update([
            'status' => $status,
            'score' => $status === 'graded' ? min((int) ($data['score'] ?? 0), $submission->max_score) : null,
            'feedback' => $data['feedback'] ?? null,
            'graded_by' => $instructor->user_id,
            'graded_at' => now(),
        ]);
        if ($status === 'graded') {
            $this->markLessonCompleted($submission->enrollment, $lesson);
        }
        $submission->user?->notify(new CourseNotification('assignment_graded', [
            'reference' => $submission->uuid, 'course' => $lesson->course->title_en,
            'amount' => (string) ($submission->score ?? ''),
        ], '/courses/my-learning'));

        return $submission->fresh();
    }

    // ---- Reviews ------------------------------------------------------------------------

    /** Enrolled students only; one review per user per course, editable. */
    public function review(User $student, Course $course, array $data): CourseReview
    {
        $enrollment = $this->activeEnrollment($student, $course);
        if (! $enrollment) {
            throw new CourseException('courses_review_not_enrolled', __('app.courses.errors.review_not_enrolled'), 403);
        }

        return CourseReview::query()->updateOrCreate(
            ['course_id' => $course->id, 'user_id' => $student->id],
            [
                'enrollment_id' => $enrollment->id,
                'rating' => (int) $data['rating'],
                'title' => $data['title'] ?? null,
                'body' => $data['body'] ?? null,
                'status' => 'published',
            ],
        );
    }

    public function moderateReview(User $admin, CourseReview $review, string $status): CourseReview
    {
        $review->update(['status' => $status]);
        $this->audit->log('courses.review_'.$status, $review, actor: $admin);

        return $review->fresh();
    }

    // ---- Certificates ---------------------------------------------------------------------

    public function certificateEligible(CourseEnrollment $enrollment): bool
    {
        $course = $enrollment->course;
        if (! $course->certificate_enabled || ! $enrollment->isActive()) {
            return false;
        }
        if ($enrollment->progress_percent < $course->certificate_min_progress_percent) {
            return false;
        }
        if ($course->certificate_requires_quiz_pass) {
            $quizLessonIds = $course->lessons()->where('type', 'quiz')->pluck('id');
            foreach ($quizLessonIds as $lessonId) {
                $passed = CourseQuizAttempt::query()
                    ->where('enrollment_id', $enrollment->id)->where('lesson_id', $lessonId)
                    ->where('passed', true)->exists();
                if (! $passed) {
                    return false;
                }
            }
        }

        return true;
    }

    public function maybeIssueCertificate(CourseEnrollment $enrollment): ?CourseCertificate
    {
        if ($existing = $enrollment->certificate) {
            return $existing->revoked_at ? null : $existing;
        }
        if (! $this->certificateEligible($enrollment)) {
            return null;
        }

        $certificate = CourseCertificate::create([
            'uuid' => (string) Str::uuid(),
            'enrollment_id' => $enrollment->id,
            'user_id' => $enrollment->user_id,
            'course_id' => $enrollment->course_id,
            'verification_code' => 'AA-CERT-'.strtoupper(Str::random(12)),
            'student_name' => $enrollment->user->name,
            'course_title' => $enrollment->course->title_en,
            'instructor_name' => $enrollment->course->instructor?->display_name,
            'issued_at' => now(),
        ]);
        $enrollment->user?->notify(new CourseNotification('certificate_issued', [
            'reference' => $certificate->verification_code, 'course' => $enrollment->course->title_en,
        ], '/courses/my-learning'));

        return $certificate;
    }

    public function verifyCertificate(string $code): ?CourseCertificate
    {
        return CourseCertificate::query()
            ->where('verification_code', strtoupper(trim($code)))
            ->whereNull('revoked_at')
            ->with(['course.category', 'course.instructor'])
            ->first();
    }
}
