<?php

namespace App\Modules\Notifications\Notifications;

use App\Models\User;

class ResetPasswordNotification extends TemplatedNotification
{
    public function __construct(public readonly string $token) {}

    protected function templateKey(): string
    {
        return 'password_reset';
    }

    protected function channels(): array
    {
        return ['mail'];
    }

    public function resetUrl(User $user): string
    {
        return url(route('password.reset', [
            'token' => $this->token,
            'email' => $user->getEmailForPasswordReset(),
        ], absolute: false));
    }

    protected function placeholders(User $user): array
    {
        return [
            'name' => $user->name,
            'app_name' => $this->appName(),
            'reset_url' => $this->resetUrl($user),
            'expiry_minutes' => (int) config('auth.passwords.users.expire', 60),
        ];
    }

    protected function fallback(User $user): array
    {
        $locale = $user->locale ?: app()->getLocale();

        return [
            'subject' => __('auth.notifications.reset_subject', ['app_name' => $this->appName()], $locale),
            'body' => __('auth.notifications.reset_body', [
                'name' => $user->name,
                'app_name' => $this->appName(),
                'url' => $this->resetUrl($user),
                'minutes' => (int) config('auth.passwords.users.expire', 60),
            ], $locale),
        ];
    }
}
