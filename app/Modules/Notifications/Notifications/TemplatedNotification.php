<?php

namespace App\Modules\Notifications\Notifications;

use App\Models\User;
use App\Modules\Notifications\Services\NotificationTemplateRenderer;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Base for template-driven notifications: content comes from
 * notification_templates (locale fallback to en) and falls back to
 * localized lang lines when no template row exists.
 */
abstract class TemplatedNotification extends Notification
{
    abstract protected function templateKey(): string;

    /** @return list<string> */
    abstract protected function channels(): array;

    /** @return array<string, scalar|null> */
    abstract protected function placeholders(User $user): array;

    /** @return array{subject: ?string, body: ?string} */
    abstract protected function fallback(User $user): array;

    public function via(object $notifiable): array
    {
        return $this->channels();
    }

    protected function appName(): string
    {
        return (string) app(SettingsService::class)->get('platform.name', config('app.name', 'ASK ASTRO'));
    }

    /** @return array{subject: ?string, body: ?string, locale: string, channel: string, key: string} */
    protected function rendered(User $user, string $channel): array
    {
        $fallback = $this->fallback($user);

        return app(NotificationTemplateRenderer::class)->renderOrFallback(
            $this->templateKey(),
            $channel,
            $user->locale ?: app()->getLocale(),
            $this->placeholders($user),
            $fallback['subject'],
            $fallback['body'],
        );
    }

    public function toMail(object $notifiable): MailMessage
    {
        $rendered = $this->rendered($notifiable, 'mail');
        $message = (new MailMessage)->subject($rendered['subject'] ?? $this->appName());

        foreach (preg_split("/\n{2,}/", trim((string) $rendered['body'])) ?: [] as $paragraph) {
            $message->line(trim($paragraph));
        }

        return $message;
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $rendered = $this->rendered($notifiable, 'database');

        return [
            'key' => $this->templateKey(),
            'subject' => $rendered['subject'],
            'body' => $rendered['body'],
            'locale' => $rendered['locale'],
        ];
    }
}
