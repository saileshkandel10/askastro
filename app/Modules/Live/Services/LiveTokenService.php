<?php

namespace App\Modules\Live\Services;

use App\Models\User;
use App\Modules\Consultations\Exceptions\AgoraNotConfiguredException;
use App\Modules\Live\Exceptions\LiveStateException;
use App\Modules\Live\Models\LiveBan;
use App\Modules\Live\Models\LiveSession;
use App\Modules\Live\Support\LiveAgoraTokenBuilder;
use App\Modules\Live\Support\LiveConfig;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Agora token issuance for live rooms, reusing the Phase 4 credentials
 * (consultation.agora_* settings). Host = publisher, everyone else =
 * audience (join-only privilege). Tokens are channel-bound and capped
 * at 1 hour; the certificate never leaves the server. When Agora is
 * unconfigured this throws AgoraNotConfiguredException and controllers
 * answer an honest 503 feature_unavailable — chat/gifts keep working.
 */
class LiveTokenService
{
    public function __construct(
        private readonly LiveConfig $config,
        private readonly LivePresenter $presenter,
    ) {}

    public function configured(): bool
    {
        return $this->config->agoraConfigured();
    }

    /**
     * @return array{provider: string, app_id: string, channel: string, uid: int, token: string, role: string, expires_at: string}
     */
    public function issue(?User $user, LiveSession $session, ?string $guestToken = null): array
    {
        $isHost = $user !== null && $user->id === $session->user_id;

        if ($isHost) {
            if (! in_array($session->status, [LiveSession::SCHEDULED, LiveSession::LIVE], true)) {
                throw new LiveStateException(__('app.live.session_not_joinable'));
            }
        } elseif (! $session->isLive()) {
            throw new LiveStateException(__('app.live.not_live'));
        }

        $restriction = $this->presenter->activeRestriction($session, $user);
        if ($restriction?->type === LiveBan::BAN) {
            throw new AuthorizationException(__('app.live.banned_from_room'));
        }

        if (! $this->config->agoraConfigured()) {
            throw new AgoraNotConfiguredException;
        }

        $ttl = $this->config->agoraTokenTtlSeconds();
        $issuedAt = time();
        // Auth users keep a stable uid; guests get a high-range uid
        // derived from their guest token (never collides with user ids
        // in practice and is stable across renewals for that guest).
        $uid = $user !== null
            ? (int) $user->id
            : 2_000_000_000 + (crc32((string) $guestToken) % 100_000_000);

        return [
            'provider' => 'agora',
            'app_id' => $this->config->agoraAppId(),
            'channel' => $session->channel_name,
            'uid' => $uid,
            'token' => LiveAgoraTokenBuilder::build(
                $this->config->agoraAppId(),
                $this->config->agoraAppCertificate(),
                $session->channel_name,
                $uid,
                $ttl,
                publisher: $isHost,
                issueTs: $issuedAt,
            ),
            'role' => $isHost ? 'host' : 'audience',
            'expires_at' => now()->setTimestamp($issuedAt + $ttl)->toIso8601String(),
        ];
    }
}
