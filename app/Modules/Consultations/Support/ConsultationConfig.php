<?php

namespace App\Modules\Consultations\Support;

use App\Modules\Settings\Services\SettingsService;

/**
 * Typed access to consultation.* settings (seeded by ConsultationSeeder,
 * admin-editable in the configuration center). Defaults here mirror the
 * seeder so the engine behaves sanely before seeding.
 */
class ConsultationConfig
{
    public function __construct(private readonly SettingsService $settings) {}

    public function billingIntervalSeconds(): int
    {
        return max(1, (int) $this->settings->get('consultation.billing_interval_seconds', 60));
    }

    public function minimumDurationSeconds(): int
    {
        return max(0, (int) $this->settings->get('consultation.minimum_duration_seconds', 60));
    }

    public function graceSeconds(): int
    {
        return max(0, (int) $this->settings->get('consultation.grace_seconds', 30));
    }

    public function initialReserveMinutes(): int
    {
        return max(1, (int) $this->settings->get('consultation.initial_reserve_minutes', 5));
    }

    public function lowBalanceWarningMinutes(): int
    {
        return max(0, (int) $this->settings->get('consultation.low_balance_warning_minutes', 2));
    }

    public function freeIntroEnabled(): bool
    {
        return (bool) $this->settings->get('consultation.free_intro_enabled', false);
    }

    public function freeIntroMinutes(): int
    {
        return max(1, (int) $this->settings->get('consultation.free_intro_minutes', 3));
    }

    public function freeIntroOncePerPair(): bool
    {
        return (bool) $this->settings->get('consultation.free_intro_once_per_pair', true);
    }

    public function requestExpirySeconds(): int
    {
        return max(1, (int) $this->settings->get('consultation.request_expiry_seconds', 120));
    }

    public function connectingTimeoutSeconds(): int
    {
        return max(1, (int) $this->settings->get('consultation.connecting_timeout_seconds', 120));
    }

    public function heartbeatTimeoutSeconds(): int
    {
        return max(1, (int) $this->settings->get('consultation.heartbeat_timeout_seconds', 90));
    }

    public function maxSessionMinutes(): int
    {
        return max(1, (int) $this->settings->get('consultation.max_session_minutes', 120));
    }

    public function agoraAppId(): string
    {
        return trim((string) $this->settings->get('consultation.agora_app_id', ''));
    }

    public function agoraAppCertificate(): string
    {
        return trim((string) $this->settings->get('consultation.agora_app_certificate', ''));
    }

    public function agoraTokenTtlSeconds(): int
    {
        return max(60, (int) $this->settings->get('consultation.agora_token_ttl_seconds', 3600));
    }

    public function agoraNotificationSecret(): string
    {
        return trim((string) $this->settings->get('consultation.agora_notification_secret', ''));
    }

    public function chatAttachmentsMaxKb(): int
    {
        return max(1, (int) $this->settings->get('consultation.chat_attachments_max_kb', 5120));
    }

    public function scheduledStartWindowMinutes(): int
    {
        return max(1, (int) $this->settings->get('consultation.scheduled_start_window_minutes', 15));
    }

    /** Audio/video require both Agora credentials; chat never does. */
    public function agoraConfigured(): bool
    {
        return $this->agoraAppId() !== '' && $this->agoraAppCertificate() !== '';
    }
}
