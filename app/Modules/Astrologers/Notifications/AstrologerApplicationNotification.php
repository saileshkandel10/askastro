<?php

namespace App\Modules\Astrologers\Notifications;

use App\Models\User;
use App\Modules\Notifications\Notifications\TemplatedNotification;

/**
 * Localized (template-driven) notification for every astrologer
 * application lifecycle transition. Database channel always; mail too
 * for approvals (template seeded) — other keys fall back to lang lines
 * if a mail template is added later.
 */
class AstrologerApplicationNotification extends TemplatedNotification
{
    public function __construct(
        private readonly string $event, // submitted|approved|rejected|corrections_requested|suspended|reactivated
        private readonly ?string $reason = null,
    ) {}

    protected function templateKey(): string
    {
        return match ($this->event) {
            'submitted' => 'astrologer_application_submitted',
            'approved' => 'astrologer_application_approved',
            'rejected' => 'astrologer_application_rejected',
            'corrections_requested' => 'astrologer_corrections_requested',
            'suspended' => 'astrologer_suspended',
            'reactivated' => 'astrologer_reactivated',
            default => 'astrologer_application_submitted',
        };
    }

    protected function channels(): array
    {
        return $this->event === 'approved' ? ['database', 'mail'] : ['database'];
    }

    protected function placeholders(User $user): array
    {
        return [
            'name' => $user->name,
            'app_name' => $this->appName(),
            'reason' => $this->reason ?? '',
        ];
    }

    protected function fallback(User $user): array
    {
        $locale = $user->locale ?: app()->getLocale();

        return [
            'subject' => trans('app.astrologer.notification_'.$this->event.'_subject', [], $locale),
            'body' => trans('app.astrologer.notification_'.$this->event.'_body', [
                'name' => $user->name, 'reason' => $this->reason ?? '',
            ], $locale),
        ];
    }
}
