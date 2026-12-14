<?php

namespace App\Modules\Identity\Policies;

use App\Models\User;
use App\Modules\Identity\Models\UserDevice;

class UserDevicePolicy
{
    public function view(User $user, UserDevice $device): bool
    {
        return $device->user_id === $user->id;
    }

    public function delete(User $user, UserDevice $device): bool
    {
        return $device->user_id === $user->id;
    }
}
