<?php

namespace App\Modules\Identity\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('users.view');
    }

    public function view(User $user, User $target): bool
    {
        return $user->hasPermission('users.view')
            || ($user->id === $target->id && $user->hasPermission('profile.view'));
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('users.create');
    }

    public function update(User $user, User $target): bool
    {
        return $user->hasPermission('users.update')
            || ($user->id === $target->id && $user->hasPermission('profile.update'));
    }

    public function delete(User $user, User $target): bool
    {
        return $user->id !== $target->id && $user->hasPermission('users.delete');
    }
}
