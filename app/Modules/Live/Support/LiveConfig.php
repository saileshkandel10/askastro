<?php

namespace App\Modules\Live\Support;

use App\Modules\Consultations\Support\ConsultationConfig;
use App\Modules\Settings\Services\SettingsService;

/**
 * Typed access to live.* / gifts.* settings (seeded by LiveSeeder).
 * Agora credentials are shared with Phase 4 consultations
 * (consultation.agora_app_id / agora_app_certificate) — one Agora
 * project serves both; the certificate never leaves the server.
 */
class LiveConfig
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly ConsultationConfig $consultation,
    ) {}

    public function agoraConfigured(): bool
    {
        return $this->consultation->agoraConfigured();
    }

    public function agoraAppId(): string
    {
        return $this->consultation->agoraAppId();
    }

    public function agoraAppCertificate(): string
    {
        return $this->consultation->agoraAppCertificate();
    }

    /** Token TTL, hard-capped at 1 hour. */
    public function agoraTokenTtlSeconds(): int
    {
        return min($this->consultation->agoraTokenTtlSeconds(), 3600);
    }

    /** A viewer counts as present while their heartbeat is this fresh. */
    public function viewerHeartbeatWindowSeconds(): int
    {
        return max(10, (int) $this->settings->get('live.viewer_heartbeat_window_seconds', 45));
    }

    public function chatSlowModeMaxSeconds(): int
    {
        return max(0, (int) $this->settings->get('live.chat_slow_mode_max_seconds', 300));
    }

    /** Platform commission on gifts, percent 0-100 (admin-editable). */
    public function giftCommissionPercent(): float
    {
        return max(0.0, min(100.0, (float) $this->settings->get('gifts.commission_percent', 20)));
    }

    public function giftCommissionBps(): int
    {
        return (int) round($this->giftCommissionPercent() * 100);
    }

    /** Shared secret for the recording/replay provider webhook (encrypted). */
    public function replayWebhookSecret(): string
    {
        return trim((string) $this->settings->get('live.replay_webhook_secret', ''));
    }
}
