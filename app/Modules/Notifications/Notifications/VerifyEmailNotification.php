<?php

namespace App\Modules\Notifications\Notifications;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

class VerifyEmailNotification extends TemplatedNotification
{
    protected function templateKey(): string
    {
        return 'email_verification';
    }

    protected function channels(): array
    {
        return ['mail'];
    }

    public function verificationUrl(User $user): string
    {
        return URL::temporarySignedRoute(
            'verification.verify',
            Carbon::now()->addMinutes((int) config('auth.verification.expire', 60)),
            ['id' => $user->getKey(), 'hash' => sha1($user->getEmailForVerification())],
        );
    }

    protected function placeholders(User $user): array
    {
        return [
            'name' => $user->name,
            'app_name' => $this->appName(),
            'verification_url' => $this->verificationUrl($user),
        ];
    }

    protected function fallback(User $user): array
    {
        $locale = $user->locale ?: app()->getLocale();

        return [
            'subject' => __('auth.notifications.verify_subject', ['app_name' => $this->appName()], $locale),
            'body' => __('auth.notifications.verify_body', [
                'name' => $user->name,
                'app_name' => $this->appName(),
                'url' => $this->verificationUrl($user),
            ], $locale),
        ];
    }
}
