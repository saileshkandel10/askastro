<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Models\Role;
use Illuminate\Http\Request;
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
