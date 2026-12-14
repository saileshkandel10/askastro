<?php

namespace App\Modules\Live\Notifications;

use App\Models\User;
use App\Modules\Live\Models\LiveSession;
use App\Modules\Notifications\Notifications\TemplatedNotification;

/**
 * In-app (database) notification to an astrologer's favoriters when a
 * live session is scheduled or goes live. Templates live_scheduled /
 * live_started are seeded by LiveSeeder (en/ne/hi); lang fallback is
 * app.live.notifications.*. No mail/push is faked.
 */
class LiveNotification extends TemplatedNotification
{
    public function __construct(
        private readonly string $key, // live_scheduled|live_started
        private readonly LiveSession $session,
    ) {}

    protected function templateKey(): string
    {
        return $this->key;
    }

    protected function channels(): array
    {
        return ['database'];
    }

    protected function placeholders(User $user): array
    {
        return [
            'name' => $user->name,
            'app_name' => $this->appName(),
            'astrologer_name' => $this->session->astrologerProfile?->display_name ?? '',
            'title' => $this->session->title,
            'scheduled_at' => $this->session->scheduled_at?->toDateTimeString() ?? '',
            'live_session_id' => $this->session->id,
        ];
    }

    protected function fallback(User $user): array
    {
        $locale = $user->locale ?: app()->getLocale();
        $line = trans('app.live.notifications.'.$this->key, [
            'astrologer_name' => $this->session->astrologerProfile?->display_name ?? '',
            'title' => $this->session->title,
            'scheduled_at' => $this->session->scheduled_at?->toDateTimeString() ?? '',
        ], $locale);
        if (! is_string($line) || $line === 'app.live.notifications.'.$this->key) {
            // Lang keys land with the coordinator's integration; never
            // store a raw key as the notification body.
            $line = $this->key === 'live_started'
                ? ($this->session->astrologerProfile?->display_name ?? 'An astrologer').' is live now: '.$this->session->title
                : ($this->session->astrologerProfile?->display_name ?? 'An astrologer').' scheduled a live session: '.$this->session->title;
        }

        return ['subject' => $line, 'body' => $line];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return array_merge(parent::toArray($notifiable), [
            'live_session_id' => $this->session->id,
            'status' => $this->session->status,
            'url' => '/live/'.$this->session->id,
        ]);
    }
}
