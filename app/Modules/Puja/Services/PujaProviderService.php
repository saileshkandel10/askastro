<?php

namespace App\Modules\Puja\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Services\RoleService;
use App\Modules\Puja\Exceptions\PujaException;
use App\Modules\Puja\Models\PujaProvider;
use App\Modules\Puja\Models\PujaProviderDocument;
use App\Modules\Puja\Notifications\PujaNotification;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Puja provider onboarding lifecycle:
 * draft -> submitted -> under_review -> approved | needs_correction | rejected
 * needs_correction -> submitted; rejected -> draft (reapply);
 * approved <-> suspended. The puja_provider role is granted on approval
 * only and removed on suspension. KYC documents stay on the private
 * disk; payout details are encrypted and only ever shown masked.
 */
class PujaProviderService
{
    public const EDITABLE = ['draft', 'needs_correction', 'rejected'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly RoleService $roles,
        private readonly SettingsService $settings,
    ) {}

    public function forUser(User $user): PujaProvider
    {
        return PujaProvider::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['status' => 'draft', 'display_name' => $user->name, 'timezone' => (string) $this->settings->get('platform.timezone', 'Asia/Kathmandu')],
        );
    }

    public function updateApplication(User $user, array $data): PujaProvider
    {
        $provider = $this->forUser($user);
        if (! in_array($provider->status, self::EDITABLE, true)) {
            throw new PujaException('puja_application_locked', __('app.puja.errors.application_locked'));
        }

        $fields = ['display_name', 'bio', 'skills', 'languages', 'service_areas', 'modes', 'weekly_availability', 'unavailable_dates', 'timezone', 'payout_method'];
        $update = array_intersect_key($data, array_flip($fields));
        foreach (['skills', 'languages', 'service_areas', 'modes'] as $list) {
            if (array_key_exists($list, $update)) {
                $update[$list] = array_values(array_filter(array_map(fn ($v) => trim((string) $v), (array) $update[$list])));
            }
        }
        // Payout details: only overwrite when a new non-empty value arrives.
        if (! empty($data['payout_details'])) {
            $update['payout_details'] = (string) $data['payout_details'];
        }
        if (! empty($data['terms_accepted'])) {
            $update['terms_accepted_at'] = now();
            $update['terms_version'] = (string) $this->settings->get('puja.terms_version', '1.0');
        }
        if ($provider->status === 'rejected') {
            $update['status'] = 'draft';
            $update['review_reason'] = null;
        }
        $provider->update($update);

        if (array_key_exists('service_ids', $data)) {
            $provider->services()->sync(array_map('intval', (array) $data['service_ids']));
        }

        return $provider->fresh(['documents', 'services']);
    }

    public function submit(User $user): PujaProvider
    {
        $provider = $this->forUser($user);
        if (! in_array($provider->status, ['draft', 'needs_correction'], true)) {
            throw new PujaException('puja_invalid_transition', __('app.puja.errors.invalid_transition'));
        }
        $missing = [];
        if (! $provider->display_name) {
            $missing[] = 'display_name';
        }
        if (empty($provider->languages)) {
            $missing[] = 'languages';
        }
        if (empty($provider->service_areas) && empty($provider->modes)) {
            $missing[] = 'service_areas';
        }
        if (! $provider->payout_method || ! $provider->payout_details) {
            $missing[] = 'payout_details';
        }
        if (! $provider->terms_accepted_at) {
            $missing[] = 'terms_accepted';
        }
        if (! $provider->documents()->where('type', 'identity')->exists()) {
            $missing[] = 'identity_document';
        }
        if ($missing !== []) {
            throw new PujaException('puja_application_incomplete', __('app.puja.errors.application_incomplete').' '.implode(', ', $missing));
        }

        $provider->update(['status' => 'submitted', 'submitted_at' => now(), 'review_reason' => null]);
        $this->audit->log('puja.provider_submitted', $provider, actor: $user);
        $this->notifyAdmins('provider_submitted', $provider);

        return $provider->fresh(['documents', 'services']);
    }

    public function storeDocument(User $user, UploadedFile $file, string $type): PujaProviderDocument
    {
        $provider = $this->forUser($user);
        if (! in_array($provider->status, array_merge(self::EDITABLE, ['submitted', 'under_review']), true)) {
            throw new PujaException('puja_application_locked', __('app.puja.errors.application_locked'));
        }
        $path = $file->store('puja/kyc/'.$provider->id, 'local');

        return $provider->documents()->create([
            'type' => $type, 'disk' => 'local', 'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime' => $file->getClientMimeType(), 'size_bytes' => $file->getSize(),
            'status' => 'uploaded',
        ]);
    }

    public function deleteDocument(User $user, PujaProviderDocument $document): void
    {
        $provider = $this->forUser($user);
        if ($document->provider_id !== $provider->id) {
            throw new PujaException('puja_forbidden', __('app.puja.errors.forbidden'), 403);
        }
        if (! in_array($provider->status, self::EDITABLE, true)) {
            throw new PujaException('puja_application_locked', __('app.puja.errors.application_locked'));
        }
        Storage::disk($document->disk)->delete($document->path);
        $document->delete();
    }

    /**
     * Admin review action: start_review|approve|needs_correction|reject|suspend|reactivate.
     */
    public function review(User $admin, PujaProvider $provider, string $action, ?string $reason = null): PujaProvider
    {
        $allowed = [
            'start_review' => ['submitted'],
            'approve' => ['submitted', 'under_review'],
            'needs_correction' => ['submitted', 'under_review'],
            'reject' => ['submitted', 'under_review'],
            'suspend' => ['approved'],
            'reactivate' => ['suspended'],
        ];
        if (! isset($allowed[$action]) || ! in_array($provider->status, $allowed[$action], true)) {
            throw new PujaException('puja_invalid_transition', __('app.puja.errors.invalid_transition'));
        }
        if (in_array($action, ['needs_correction', 'reject', 'suspend'], true) && ! $reason) {
            throw new PujaException('puja_reason_required', __('app.puja.errors.reason_required'));
        }

        DB::transaction(function () use ($admin, $provider, $action, $reason) {
            $from = $provider->status;
            $update = ['reviewed_by' => $admin->id, 'reviewed_at' => now(), 'review_reason' => $reason];
            match ($action) {
                'start_review' => $update['status'] = 'under_review',
                'approve', 'reactivate' => $update += ['status' => 'approved', 'suspended_at' => null],
                'needs_correction' => $update['status'] = 'needs_correction',
                'reject' => $update['status'] = 'rejected',
                'suspend' => $update += ['status' => 'suspended', 'suspended_at' => now(), 'is_available' => false],
            };
            $provider->update($update);

            $user = $provider->user;
            if (in_array($action, ['approve', 'reactivate'], true)) {
                $this->roles->assign($user, 'puja_provider', $admin);
            }
            if ($action === 'suspend') {
                $role = Role::findBySlug('puja_provider');
                if ($role) {
                    $user->roles()->detach($role->id);
                    $user->unsetRelation('roles');
                    $user->forgetPermissionCache();
                }
            }
            $this->audit->log('puja.provider_'.$action, $provider, ['from' => $from, 'to' => $provider->status, 'reason' => $reason], actor: $admin);
        });

        $provider->user?->notify(new PujaNotification('provider_'.$action, [
            'reference' => 'PUJA-PROVIDER-'.$provider->id,
            'reason' => $reason ?? '',
        ], '/e-puja/provider/apply'));

        return $provider->fresh(['documents', 'services', 'user']);
    }

    /** Approved-provider availability + offered services. */
    public function updateAvailability(User $user, array $data): PujaProvider
    {
        $provider = $this->forUser($user);
        if (! $provider->isApproved()) {
            throw new PujaException('puja_provider_not_approved', __('app.puja.errors.provider_not_approved'), 403);
        }
        $provider->update(array_intersect_key($data, array_flip(['is_available', 'weekly_availability', 'unavailable_dates', 'service_areas', 'modes', 'languages', 'timezone'])));
        if (array_key_exists('service_ids', $data)) {
            $provider->services()->sync(array_map('intval', (array) $data['service_ids']));
        }
        $this->audit->log('puja.provider_availability_updated', $provider, ['is_available' => $provider->is_available], actor: $user);

        return $provider->fresh(['documents', 'services']);
    }

    private function notifyAdmins(string $key, PujaProvider $provider): void
    {
        User::query()->whereHas('roles', fn ($q) => $q->whereIn('slug', ['super_admin', 'admin']))
            ->each(fn (User $admin) => $admin->notify(new PujaNotification($key, [
                'reference' => 'PUJA-PROVIDER-'.$provider->id,
                'service' => $provider->display_name ?? '',
            ], '/admin/puja/providers')));
    }
}
