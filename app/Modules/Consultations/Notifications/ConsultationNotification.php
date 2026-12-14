<?php

namespace App\Modules\Consultations\Notifications;

use App\Models\User;
use App\Modules\Consultations\Models\ConsultationSession;
use App\Modules\Finance\Support\Money;
use App\Modules\Notifications\Notifications\TemplatedNotification;

/**
 * Template-driven consultation lifecycle notification (en/ne/hi templates
 * seeded by ConsultationSeeder; lang fallback app.consultation.notifications.*).
 *
 * Keys: consultation_requested, consultation_accepted, consultation_rejected,
 * consultation_cancelled, consultation_completed, consultation_low_balance,
 * consultation_dispute_opened, consultation_dispute_resolved,
 * consultation_reminder.
 */
class ConsultationNotification extends TemplatedNotification
{
    /** Keys that also go by mail; the rest are database-only (time-sensitive). */
    private const MAIL_KEYS = [
        'consultation_completed',
        'consultation_dispute_opened',
        'consultation_dispute_resolved',
    ];

    public function __construct(
        private readonly string $key,
        private readonly ConsultationSession $session,
        private readonly ?int $amountPaisa = null,
        private readonly ?string $reason = null,
    ) {}

    protected function templateKey(): string
    {
        return $this->key;
    }

    protected function channels(): array
    {
        return in_array($this->key, self::MAIL_KEYS, true) ? ['database', 'mail'] : ['database'];
    }

    protected function placeholders(User $user): array
    {
        $request = $this->session->request;

        return [
            'name' => $user->name,
            'app_name' => $this->appName(),
            'customer_name' => $this->session->customer?->name ?? '',
            'astrologer_name' => $this->session->astrologerProfile?->display_name ?? '',
            'type' => $request?->type ?? '',
            'amount' => Money::toDecimalString($this->amountPaisa ?? $this->session->gross_paisa, false),
            'currency' => $this->session->currency,
            'reason' => $this->reason ?? '',
            'scheduled_at' => $request?->scheduled_at?->toDateTimeString() ?? '',
            'session_uuid' => $this->session->uuid,
        ];
    }

    protected function fallback(User $user): array
    {
        $locale = $user->locale ?: app()->getLocale();
        $line = trans('app.consultation.notifications.'.$this->key, [
            'astrologer_name' => $this->session->astrologerProfile?->display_name ?? '',
            'customer_name' => $this->session->customer?->name ?? '',
            'amount' => Money::toDecimalString($this->amountPaisa ?? $this->session->gross_paisa, false),
            'currency' => $this->session->currency,
            'reason' => $this->reason ?? '',
        ], $locale);

        return ['subject' => $line, 'body' => $line];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return array_merge(parent::toArray($notifiable), [
            'session_uuid' => $this->session->uuid,
            'state' => $this->session->state,
        ]);
    }
}
