<?php

namespace App\Modules\Identity\Policies;

use App\Models\User;
use App\Modules\Settings\Models\Setting;

class SettingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('settings.view');
    }

    public function view(User $user, Setting $setting): bool
    {
        return $user->hasPermission('settings.view');
    }

    public function update(User $user, ?Setting $setting = null): bool
    {
        return $user->hasPermission('settings.update');
    }
}
