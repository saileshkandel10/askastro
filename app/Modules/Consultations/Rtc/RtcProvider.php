<?php

namespace App\Modules\Consultations\Rtc;

use App\Models\User;
use App\Modules\Consultations\Models\ConsultationSession;

/**
 * Real-time audio/video provider adapter point.
 *
 * Agora is the implemented provider (AgoraProvider). ZegoCloud is the
 * documented future alternative: implement this contract in a
 * ZegoProvider (server-side token04 generation from its own encrypted
 * settings, e.g. consultation.zego_app_id / zego_server_secret seeded
 * the same way as the Agora keys), bind it in AppServiceProvider in
 * place of AgoraProvider, and add its webhook route beside the Agora
 * one. No Zego adapter exists yet — deliberately no fake implementation.
 * See Rtc/README.md.
 */
interface RtcProvider
{
    /** Provider key stored on call_sessions.provider ('agora', ...). */
    public function name(): string;

    /** True only when real credentials are configured server-side. */
    public function configured(): bool;

    /**
     * Issue a publisher token for a participant. Authorization, session
     * type/state checks live in RtcTokenService; implementations assume
     * they passed and must never return the provider secret/certificate.
     *
     * @return array{app_id: string, channel: string, uid: int, token: string, expires_at: string, provider: string}
     */
    public function issueToken(User $user, ConsultationSession $session): array;
}
