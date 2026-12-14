<?php

namespace App\Modules\Notifications\Notifications;

use App\Models\User;

class WelcomeNotification extends TemplatedNotification
{
    protected function templateKey(): string
    {
        return 'welcome';
    }

    protected function channels(): array
    {
        return ['mail', 'database'];
    }

    protected function placeholders(User $user): array
    {
        return ['name' => $user->name, 'app_name' => $this->appName()];
    }

    protected function fallback(User $user): array
    {
        $locale = $user->locale ?: app()->getLocale();

        return [
            'subject' => __('auth.notifications.welcome_subject', ['app_name' => $this->appName()], $locale),
            'body' => __('auth.notifications.welcome_body', ['name' => $user->name, 'app_name' => $this->appName()], $locale),
        ];
    }
}
