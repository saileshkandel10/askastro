<?php

namespace App\Modules\Courses\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Courses\Exceptions\CourseException;
use App\Modules\Courses\Models\CourseInstructor;
use App\Modules\Courses\Models\CourseInstructorDocument;
use App\Modules\Courses\Notifications\CourseNotification;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Services\RoleService;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Instructor onboarding:
 * draft -> submitted -> under_review -> approved | needs_correction | rejected
 * needs_correction -> submitted; rejected -> draft (reapply);
 * approved <-> suspended. The instructor role is granted on approval
 * only and removed on suspension. KYC documents stay on the private
 * disk; payout details are encrypted and only ever shown masked.
 */
class CourseInstructorService
{
    public const EDITABLE = ['draft', 'needs_correction', 'rejected'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly RoleService $roles,
        private readonly SettingsService $settings,
    ) {}

    public function forUser(User $user): CourseInstructor
    {
        return CourseInstructor::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['status' => 'draft', 'display_name' => $user->name, 'contact_email' => $user->email],
        );
    }

    public function approvedFor(User $user): CourseInstructor
    {
        $instructor = CourseInstructor::query()->where('user_id', $user->id)->first();
        if (! $instructor || ! $instructor->isApproved()) {
            throw new CourseException('courses_instructor_not_approved', __('app.courses.errors.instructor_not_approved'), 403);
        }

        return $instructor;
    }

    public function updateApplication(User $user, array $data): CourseInstructor
    {
        $instructor = $this->forUser($user);
        if (! in_array($instructor->status, self::EDITABLE, true)) {
            throw new CourseException('courses_application_locked', __('app.courses.errors.application_locked'));
        }

        $fields = ['display_name', 'headline', 'bio', 'expertise', 'languages', 'contact_email', 'contact_phone', 'payout_method'];
        $update = array_intersect_key($data, array_flip($fields));
        if (! empty($update['display_name']) && ! $instructor->slug) {
            $update['slug'] = $this->uniqueSlug($update['display_name'], $instructor->id);
        }
        // Payout details: only overwrite when a new non-empty value arrives.
        if (! empty($data['payout_details'])) {
            $update['payout_details'] = (string) $data['payout_details'];
        }
        if (! empty($data['terms_accepted'])) {
            $update['terms_accepted_at'] = now();
            $update['terms_version'] = (string) $this->settings->get('courses.terms_version', '1.0');
        }
        if ($instructor->status === 'rejected') {
            $update['status'] = 'draft';
            $update['review_reason'] = null;
        }
        $instructor->update($update);

        return $instructor->fresh('documents');
    }

    public function submit(User $user): CourseInstructor
    {
        $instructor = $this->forUser($user);
        if (! in_array($instructor->status, ['draft', 'needs_correction'], true)) {
            throw new CourseException('courses_invalid_transition', __('app.courses.errors.invalid_transition'));
        }
        $missing = [];
        foreach (['display_name', 'headline', 'bio', 'contact_phone'] as $field) {
            if (! $instructor->{$field}) {
                $missing[] = $field;
            }
        }
        if (empty($instructor->languages)) {
            $missing[] = 'languages';
        }
        if (! $instructor->payout_method || ! $instructor->payout_details) {
            $missing[] = 'payout_details';
        }
        if (! $instructor->terms_accepted_at) {
            $missing[] = 'terms_accepted';
        }
        if (! $instructor->documents()->where('type', 'identity')->exists()) {
            $missing[] = 'identity_document';
        }
        if ($missing !== []) {
            throw new CourseException('courses_application_incomplete', __('app.courses.errors.application_incomplete').' '.implode(', ', $missing));
        }
        if (! $instructor->slug) {
            $instructor->slug = $this->uniqueSlug($instructor->display_name, $instructor->id);
        }

        $instructor->update(['status' => 'submitted', 'submitted_at' => now(), 'review_reason' => null, 'slug' => $instructor->slug]);
        $this->audit->log('courses.instructor_submitted', $instructor, actor: $user);
        $this->notifyAdmins($instructor);

        return $instructor->fresh('documents');
    }

    public function storeDocument(User $user, UploadedFile $file, string $type): CourseInstructorDocument
    {
        $instructor = $this->forUser($user);
        if (! in_array($instructor->status, array_merge(self::EDITABLE, ['submitted', 'under_review']), true)) {
            throw new CourseException('courses_application_locked', __('app.courses.errors.application_locked'));
        }
        $path = $file->store('courses/kyc/'.$instructor->id, 'local'); // private disk

        return $instructor->documents()->create([
            'type' => $type, 'disk' => 'local', 'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime' => $file->getClientMimeType(), 'size_bytes' => $file->getSize(),
            'status' => 'uploaded',
        ]);
    }

    public function deleteDocument(User $user, CourseInstructorDocument $document): void
    {
        $instructor = $this->forUser($user);
        if ($document->instructor_id !== $instructor->id) {
            throw new CourseException('courses_forbidden', __('app.courses.errors.forbidden'), 403);
        }
        if (! in_array($instructor->status, self::EDITABLE, true)) {
            throw new CourseException('courses_application_locked', __('app.courses.errors.application_locked'));
        }
        Storage::disk($document->disk)->delete($document->path);
        $document->delete();
    }

    /** Admin review: start_review|approve|needs_correction|reject|suspend|reactivate. */
    public function review(User $admin, CourseInstructor $instructor, string $action, ?string $reason = null): CourseInstructor
    {
        $allowed = [
            'start_review' => ['submitted'],
            'approve' => ['submitted', 'under_review'],
            'needs_correction' => ['submitted', 'under_review'],
            'reject' => ['submitted', 'under_review'],
            'suspend' => ['approved'],
            'reactivate' => ['suspended'],
        ];
        if (! isset($allowed[$action]) || ! in_array($instructor->status, $allowed[$action], true)) {
            throw new CourseException('courses_invalid_transition', __('app.courses.errors.invalid_transition'));
        }
        if (in_array($action, ['needs_correction', 'reject', 'suspend'], true) && ! $reason) {
            throw new CourseException('courses_reason_required', __('app.courses.errors.reason_required'));
        }

        DB::transaction(function () use ($admin, $instructor, $action, $reason) {
            $from = $instructor->status;
            $update = ['reviewed_by' => $admin->id, 'reviewed_at' => now(), 'review_reason' => $reason];
            match ($action) {
                'start_review' => $update['status'] = 'under_review',
                'approve', 'reactivate' => $update += ['status' => 'approved', 'suspended_at' => null],
                'needs_correction' => $update['status'] = 'needs_correction',
                'reject' => $update['status'] = 'rejected',
                'suspend' => $update += ['status' => 'suspended', 'suspended_at' => now()],
            };
            $instructor->update($update);

            $user = $instructor->user;
            if (in_array($action, ['approve', 'reactivate'], true)) {
                $this->roles->assign($user, 'instructor', $admin);
            }
            if ($action === 'suspend') {
                $role = Role::findBySlug('instructor');
                if ($role) {
                    $user->roles()->detach($role->id);
                    $user->unsetRelation('roles');
                    $user->forgetPermissionCache();
                }
            }
            $this->audit->log('courses.instructor_'.$action, $instructor, ['from' => $from, 'to' => $instructor->status, 'reason' => $reason], actor: $admin);
        });

        $instructor->user?->notify(new CourseNotification('instructor_'.$action, [
            'reference' => 'COURSES-INSTRUCTOR-'.$instructor->id,
            'reason' => $reason ?? '',
        ], '/courses/instructor/apply'));

        return $instructor->fresh(['documents', 'user']);
    }

    /** Admin sets the instructor commission override (null = category/global). */
    public function setCommissionOverride(User $admin, CourseInstructor $instructor, ?int $percentBps): CourseInstructor
    {
        $instructor->update(['commission_percent_bps' => $percentBps]);
        $this->audit->log('courses.instructor_commission_updated', $instructor, ['commission_percent_bps' => $percentBps], actor: $admin);

        return $instructor->fresh(['documents', 'user']);
    }

    private function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'instructor';
        $slug = $base;
        $i = 1;
        while (CourseInstructor::query()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.(++$i);
        }

        return $slug;
    }

    private function notifyAdmins(CourseInstructor $instructor): void
    {
        User::query()->whereHas('roles', fn ($q) => $q->whereIn('slug', ['super_admin', 'admin']))
            ->each(fn (User $admin) => $admin->notify(new CourseNotification('instructor_submitted', [
                'reference' => 'COURSES-INSTRUCTOR-'.$instructor->id,
                'course' => $instructor->display_name ?? '',
            ], '/admin/courses/instructors')));
    }
}
