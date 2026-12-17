<?php

namespace App\Modules\Puja\Notifications;

use App\Models\User;
use App\Modules\Notifications\Notifications\TemplatedNotification;

/**
 * In-app (database) e-Puja notification. Content comes from a seeded
 * notification template when present, otherwise localized lang lines
 * app.puja.notifications.{key}_subject / _body with :reference etc.
 */
class PujaNotification extends TemplatedNotification
{
    /** @param array<string, scalar|null> $data placeholders (reference, service, amount...) */
    public function __construct(
        private readonly string $key,
        private readonly array $data = [],
        private readonly ?string $url = null,
    ) {}

    protected function templateKey(): string
    {
        return 'puja.'.$this->key;
    }

    protected function channels(): array
    {
        return ['database'];
    }

    protected function placeholders(User $user): array
    {
        return array_merge(['app_name' => $this->appName(), 'name' => $user->name], $this->data);
    }

    protected function fallback(User $user): array
    {
        $locale = $user->locale ?: app()->getLocale();
        $replace = [];
        foreach ($this->placeholders($user) as $k => $v) {
            $replace[':'.$k] = (string) ($v ?? '');
        }

        return [
            'subject' => strtr((string) trans('app.puja.notifications.'.$this->key.'_subject', [], $locale), $replace),
            'body' => strtr((string) trans('app.puja.notifications.'.$this->key.'_body', [], $locale), $replace),
        ];
    }

    public function toArray(object $notifiable): array
    {
        return array_merge(parent::toArray($notifiable), [
            'puja_key' => $this->key,
            'reference' => $this->data['reference'] ?? null,
            'url' => $this->url,
        ]);
    }
}
