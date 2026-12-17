<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class RoleService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Assign a role by slug. When an actor/request is supplied (admin action)
     * the assignment is audited; system assignments (registration default,
     * seeding) pass no actor and are recorded with a null actor.
     */
    public function assign(User $user, string $slug, ?User $actor = null, ?Request $request = null): void
    {
        // Final-audit fix: privileged roles may only be granted by a
        // super_admin actor. System assignments (no actor: registration
        // default, seeding) are unaffected; approval flows assign only
        // their own operator role. Previously the direct API role-sync
        // endpoint bypassed AdminManagementService's guard entirely.
        if ($actor !== null && in_array($slug, ['super_admin', 'admin'], true) && ! $actor->isSuperAdmin()) {
            throw ValidationException::withMessages(['roles' => [__('app.admin.protected_super_admin')]]);
        }

        $role = Role::findBySlug($slug)
            ?? throw new InvalidArgumentException("Unknown role [{$slug}]. Seed roles first.");

        $alreadyHad = $user->hasRole($slug);

        $user->roles()->syncWithoutDetaching([
            $role->id => ['assigned_at' => now()],
        ]);
        $user->unsetRelation('roles');
        $user->forgetPermissionCache();

        if (! $alreadyHad) {
            $this->audit->log(
                action: 'identity.role_assigned',
                subject: $user,
                changes: ['role' => $slug],
                actor: $actor,
                request: $request,
            );
        }
    }

    /**
     * Replace a user's roles with the given slugs (admin action, audited).
     *
     * @param  list<string>  $slugs
     */
    public function sync(User $user, array $slugs, ?User $actor = null, ?Request $request = null): void
    {
        $roles = Role::query()->whereIn('slug', $slugs)->get();

        if ($roles->count() !== count(array_unique($slugs))) {
            throw new InvalidArgumentException('One or more role slugs are unknown.');
        }

        $old = $user->roles()->pluck('slug')->all();

        if ($actor !== null) {
            $grantsSuper = in_array('super_admin', $slugs, true) && ! in_array('super_admin', $old, true);
            $stripsSuper = in_array('super_admin', $old, true) && ! in_array('super_admin', $slugs, true);
            if (($grantsSuper || $stripsSuper) && ! $actor->isSuperAdmin()) {
                throw ValidationException::withMessages(['roles' => [__('app.admin.protected_super_admin')]]);
            }
            if ($stripsSuper && User::query()->whereHas('roles', fn ($q) => $q->where('slug', 'super_admin'))->count() <= 1) {
                throw ValidationException::withMessages(['roles' => [__('app.admin.last_super_admin')]]);
            }
        }

        $user->roles()->sync(
            $roles->mapWithKeys(fn (Role $r) => [$r->id => ['assigned_at' => now()]])->all()
        );
        $user->unsetRelation('roles');
        $user->forgetPermissionCache();

        $this->audit->log(
            action: 'identity.roles_synced',
            subject: $user,
            changes: ['old' => $old, 'new' => array_values($slugs)],
            actor: $actor,
            request: $request,
        );
    }
}
