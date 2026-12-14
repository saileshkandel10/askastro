<?php

namespace App\Modules\Identity\Policies;

use App\Models\User;
use App\Modules\Identity\Models\Role;

class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('roles.view');
    }

    public function view(User $user, Role $role): bool
    {
        return $user->hasPermission('roles.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('roles.create');
    }

    public function update(User $user, ?Role $role = null): bool
    {
        return $user->hasPermission('roles.update');
    }

    public function delete(User $user, Role $role): bool
    {
        // System roles are never deletable through the application.
        return ! $role->is_system && $user->hasPermission('roles.delete');
    }
}
