<?php

namespace App\Modules\Shop\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Services\RoleService;
use App\Modules\Settings\Services\SettingsService;
use App\Modules\Shop\Exceptions\ShopException;
use App\Modules\Shop\Models\ShopVendor;
use App\Modules\Shop\Models\ShopVendorDocument;
use App\Modules\Shop\Notifications\ShopNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * AstroShop vendor onboarding:
 * draft -> submitted -> under_review -> approved | needs_correction | rejected
 * needs_correction -> submitted; rejected -> draft (reapply);
 * approved <-> suspended. The shop_vendor role is granted on approval
 * only and removed on suspension. KYC documents stay on the private
 * disk; payout details are encrypted and only ever shown masked.
 */
class ShopVendorService
{
    public const EDITABLE = ['draft', 'needs_correction', 'rejected'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly RoleService $roles,
        private readonly SettingsService $settings,
    ) {}

    public function forUser(User $user): ShopVendor
    {
        return ShopVendor::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['status' => 'draft', 'shop_name' => $user->name, 'contact_email' => $user->email],
        );
    }

    public function approvedFor(User $user): ShopVendor
    {
        $vendor = ShopVendor::query()->where('user_id', $user->id)->first();
        if (! $vendor || ! $vendor->isApproved()) {
            throw new ShopException('shop_vendor_not_approved', __('app.shop.errors.vendor_not_approved'), 403);
        }

        return $vendor;
    }

    public function updateApplication(User $user, array $data): ShopVendor
    {
        $vendor = $this->forUser($user);
        if (! in_array($vendor->status, self::EDITABLE, true)) {
            throw new ShopException('shop_application_locked', __('app.shop.errors.application_locked'));
        }

        $fields = ['shop_name', 'description', 'contact_email', 'contact_phone', 'province', 'district', 'municipality', 'ward', 'street', 'payout_method'];
        $update = array_intersect_key($data, array_flip($fields));
        if (! empty($update['shop_name']) && ! $vendor->slug) {
            $update['slug'] = $this->uniqueSlug($update['shop_name'], $vendor->id);
        }
        // Payout details: only overwrite when a new non-empty value arrives.
        if (! empty($data['payout_details'])) {
            $update['payout_details'] = (string) $data['payout_details'];
        }
        if (! empty($data['terms_accepted'])) {
            $update['terms_accepted_at'] = now();
            $update['terms_version'] = (string) $this->settings->get('shop.terms_version', '1.0');
        }
        if ($vendor->status === 'rejected') {
            $update['status'] = 'draft';
            $update['review_reason'] = null;
        }
        $vendor->update($update);

        return $vendor->fresh('documents');
    }

    public function submit(User $user): ShopVendor
    {
        $vendor = $this->forUser($user);
        if (! in_array($vendor->status, ['draft', 'needs_correction'], true)) {
            throw new ShopException('shop_invalid_transition', __('app.shop.errors.invalid_transition'));
        }
        $missing = [];
        foreach (['shop_name', 'contact_phone', 'province', 'district', 'municipality'] as $field) {
            if (! $vendor->{$field}) {
                $missing[] = $field;
            }
        }
        if (! $vendor->payout_method || ! $vendor->payout_details) {
            $missing[] = 'payout_details';
        }
        if (! $vendor->terms_accepted_at) {
            $missing[] = 'terms_accepted';
        }
        if (! $vendor->documents()->where('type', 'identity')->exists()) {
            $missing[] = 'identity_document';
        }
        if ($missing !== []) {
            throw new ShopException('shop_application_incomplete', __('app.shop.errors.application_incomplete').' '.implode(', ', $missing));
        }
        if (! $vendor->slug) {
            $vendor->slug = $this->uniqueSlug($vendor->shop_name, $vendor->id);
        }

        $vendor->update(['status' => 'submitted', 'submitted_at' => now(), 'review_reason' => null, 'slug' => $vendor->slug]);
        $this->audit->log('shop.vendor_submitted', $vendor, actor: $user);
        $this->notifyAdmins($vendor);

        return $vendor->fresh('documents');
    }

    public function storeDocument(User $user, UploadedFile $file, string $type): ShopVendorDocument
    {
        $vendor = $this->forUser($user);
        if (! in_array($vendor->status, array_merge(self::EDITABLE, ['submitted', 'under_review']), true)) {
            throw new ShopException('shop_application_locked', __('app.shop.errors.application_locked'));
        }
        $path = $file->store('shop/kyc/'.$vendor->id, 'local'); // private disk

        return $vendor->documents()->create([
            'type' => $type, 'disk' => 'local', 'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime' => $file->getClientMimeType(), 'size_bytes' => $file->getSize(),
            'status' => 'uploaded',
        ]);
    }

    public function deleteDocument(User $user, ShopVendorDocument $document): void
    {
        $vendor = $this->forUser($user);
        if ($document->vendor_id !== $vendor->id) {
            throw new ShopException('shop_forbidden', __('app.shop.errors.forbidden'), 403);
        }
        if (! in_array($vendor->status, self::EDITABLE, true)) {
            throw new ShopException('shop_application_locked', __('app.shop.errors.application_locked'));
        }
        Storage::disk($document->disk)->delete($document->path);
        $document->delete();
    }

    /** Admin review: start_review|approve|needs_correction|reject|suspend|reactivate. */
    public function review(User $admin, ShopVendor $vendor, string $action, ?string $reason = null): ShopVendor
    {
        $allowed = [
            'start_review' => ['submitted'],
            'approve' => ['submitted', 'under_review'],
            'needs_correction' => ['submitted', 'under_review'],
            'reject' => ['submitted', 'under_review'],
            'suspend' => ['approved'],
            'reactivate' => ['suspended'],
        ];
        if (! isset($allowed[$action]) || ! in_array($vendor->status, $allowed[$action], true)) {
            throw new ShopException('shop_invalid_transition', __('app.shop.errors.invalid_transition'));
        }
        if (in_array($action, ['needs_correction', 'reject', 'suspend'], true) && ! $reason) {
            throw new ShopException('shop_reason_required', __('app.shop.errors.reason_required'));
        }

        DB::transaction(function () use ($admin, $vendor, $action, $reason) {
            $from = $vendor->status;
            $update = ['reviewed_by' => $admin->id, 'reviewed_at' => now(), 'review_reason' => $reason];
            match ($action) {
                'start_review' => $update['status'] = 'under_review',
                'approve', 'reactivate' => $update += ['status' => 'approved', 'suspended_at' => null],
                'needs_correction' => $update['status'] = 'needs_correction',
                'reject' => $update['status'] = 'rejected',
                'suspend' => $update += ['status' => 'suspended', 'suspended_at' => now()],
            };
            $vendor->update($update);

            $user = $vendor->user;
            if (in_array($action, ['approve', 'reactivate'], true)) {
                $this->roles->assign($user, 'shop_vendor', $admin);
            }
            if ($action === 'suspend') {
                $role = Role::findBySlug('shop_vendor');
                if ($role) {
                    $user->roles()->detach($role->id);
                    $user->unsetRelation('roles');
                    $user->forgetPermissionCache();
                }
            }
            $this->audit->log('shop.vendor_'.$action, $vendor, ['from' => $from, 'to' => $vendor->status, 'reason' => $reason], actor: $admin);
        });

        $vendor->user?->notify(new ShopNotification('vendor_'.$action, [
            'reference' => 'SHOP-VENDOR-'.$vendor->id,
            'reason' => $reason ?? '',
        ], '/shop/vendor/apply'));

        return $vendor->fresh(['documents', 'user']);
    }

    /** Admin sets the vendor commission override (null = category/global). */
    public function setCommissionOverride(User $admin, ShopVendor $vendor, ?int $percentBps): ShopVendor
    {
        $vendor->update(['commission_percent_bps' => $percentBps]);
        $this->audit->log('shop.vendor_commission_updated', $vendor, ['commission_percent_bps' => $percentBps], actor: $admin);

        return $vendor->fresh(['documents', 'user']);
    }

    private function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'shop';
        $slug = $base;
        $i = 1;
        while (ShopVendor::query()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.(++$i);
        }

        return $slug;
    }

    private function notifyAdmins(ShopVendor $vendor): void
    {
        User::query()->whereHas('roles', fn ($q) => $q->whereIn('slug', ['super_admin', 'admin']))
            ->each(fn (User $admin) => $admin->notify(new ShopNotification('vendor_submitted', [
                'reference' => 'SHOP-VENDOR-'.$vendor->id,
                'shop' => $vendor->shop_name ?? '',
            ], '/admin/shop/vendors')));
    }
}
