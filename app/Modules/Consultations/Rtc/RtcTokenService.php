<?php

namespace App\Modules\Consultations\Rtc;

use App\Models\User;
use App\Modules\Consultations\Exceptions\AgoraNotConfiguredException;
use App\Modules\Consultations\Exceptions\ConsultationStateException;
use App\Modules\Consultations\Models\ConsultationSession;
use App\Modules\Consultations\Services\ChatService;
use Illuminate\Validation\ValidationException;

/**
 * Token issuance policy (provider-agnostic): participants only, audio/
 * video sessions only, while accepted/connecting/active. The same
 * endpoint serves first join and token renewal (client calls again
 * before expires_at / on onTokenPrivilegeWillExpire). Unconfigured
 * provider is an honest 503 (AgoraNotConfiguredException), never a
 * fabricated token.
 */
class RtcTokenService
{
    public function __construct(
        private readonly RtcProvider $provider,
        private readonly ChatService $chat,
    ) {}

    public function configured(): bool
    {
        return $this->provider->configured();
    }

    /**
     * @return array{app_id: string, channel: string, uid: int, token: string, expires_at: string, provider: string}
     */
    public function issueToken(User $user, ConsultationSession $session): array
    {
        $this->chat->assertParticipant($user, $session);
        $session->loadMissing('request');

        if (! in_array($session->request?->type, ['audio', 'video'], true)) {
            throw ValidationException::withMessages([
                'type' => __('app.consultation.rtc_not_applicable'),
            ]);
        }
        if (! in_array($session->state, [
            ConsultationSession::ACCEPTED,
            ConsultationSession::CONNECTING,
            ConsultationSession::ACTIVE,
        ], true)) {
            throw new ConsultationStateException(
                $session->state, null, __('app.consultation.rtc_session_not_ready'),
            );
        }
        if (! $this->provider->configured()) {
            throw new AgoraNotConfiguredException;
        }

        return $this->provider->issueToken($user, $session);
    }
}
