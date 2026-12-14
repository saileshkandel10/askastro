<?php

namespace App\Modules\Consultations\Rtc;

use App\Models\User;
use App\Modules\Consultations\Exceptions\AgoraNotConfiguredException;
use App\Modules\Consultations\Models\ConsultationSession;
use App\Modules\Consultations\Support\ConsultationConfig;

/**
 * Agora RTC provider. Credentials come from encrypted DB settings
 * (consultation.agora_app_id / agora_app_certificate) and never leave
 * the server: clients receive only app_id + a short-lived token.
 */
class AgoraProvider implements RtcProvider
{
    public function __construct(private readonly ConsultationConfig $config) {}

    public function name(): string
    {
        return 'agora';
    }

    public function configured(): bool
    {
        return $this->config->agoraConfigured();
    }

    public function issueToken(User $user, ConsultationSession $session): array
    {
        if (! $this->configured()) {
            throw new AgoraNotConfiguredException;
        }

        // TTL is capped at 3600s regardless of the setting value.
        $ttl = min($this->config->agoraTokenTtlSeconds(), 3600);
        $issuedAt = time();
        // Stable numeric uid per user so reconnects/renewals keep identity.
        $uid = (int) $user->id;

        return [
            'provider' => $this->name(),
            'app_id' => $this->config->agoraAppId(),
            'channel' => $session->channel_name,
            'uid' => $uid,
            'token' => AgoraAccessToken2::buildRtcToken(
                $this->config->agoraAppId(),
                $this->config->agoraAppCertificate(),
                $session->channel_name,
                $uid,
                $ttl,
                $issuedAt,
            ),
            'expires_at' => now()->setTimestamp($issuedAt + $ttl)->toIso8601String(),
        ];
    }

    public function notificationSecretConfigured(): bool
    {
        return $this->config->agoraNotificationSecret() !== '';
    }

    /**
     * Verify an Agora notification (webhook) signature. Agora sends the
     * HMAC-SHA256 of the raw request body keyed with the notification
     * secret (hex) in the `Agora-Signature` header, and the same value
     * in `Agora-Signature-V2` on newer notification versions; either
     * header matching (constant-time) is accepted. NOTE for part D:
     * re-confirm the V2 scheme against the Agora console/docs for the
     * enabled notification version before go-live — if V2 there signs
     * additional fields (e.g. a timestamp), tighten this check.
     */
    public function verifyNotificationSignature(string $rawBody, ?string $signature, ?string $signatureV2): bool
    {
        $secret = $this->config->agoraNotificationSecret();
        if ($secret === '') {
            return false;
        }
        $expected = hash_hmac('sha256', $rawBody, $secret);

        foreach ([$signature, $signatureV2] as $candidate) {
            if ($candidate !== null && $candidate !== '' && hash_equals($expected, strtolower(trim($candidate)))) {
                return true;
            }
        }

        return false;
    }
}
