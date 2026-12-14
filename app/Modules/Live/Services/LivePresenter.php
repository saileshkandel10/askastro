<?php

namespace App\Modules\Live\Services;

use App\Models\User;
use App\Modules\Live\Models\Gift;
use App\Modules\Live\Models\GiftTransaction;
use App\Modules\Live\Models\LiveBan;
use App\Modules\Live\Models\LiveChatMessage;
use App\Modules\Live\Models\LiveSession;
use App\Modules\Live\Models\LiveViewer;
use App\Modules\Live\Support\LiveConfig;

/** Array shapes shared by Inertia props, JSON polling and API v1. */
class LivePresenter
{
    public function __construct(private readonly LiveConfig $config) {}

    public function currentViewerCount(LiveSession $session): int
    {
        if (! $session->isLive()) {
            return 0;
        }

        return LiveViewer::query()
            ->where('live_session_id', $session->id)
            ->whereNull('left_at')
            ->where('last_heartbeat_at', '>=', now()->subSeconds($this->config->viewerHeartbeatWindowSeconds()))
            ->count();
    }

    /** Active mute/ban row for a user in a session, if any. */
    public function activeRestriction(LiveSession $session, ?User $user): ?LiveBan
    {
        if ($user === null) {
            return null;
        }

        return LiveBan::query()
            ->where('live_session_id', $session->id)
            ->where('user_id', $user->id)
            ->active()
            ->first();
    }

    public function isModerator(?User $user): bool
    {
        return $user !== null && $user->hasAnyPermission(['live.moderate', 'live.admin.update']);
    }

    /**
     * @param  bool  $withReplayUrl  only true after replay authorization passed
     * @return array<string, mixed>
     */
    public function session(LiveSession $session, ?User $viewer = null, bool $withReplayUrl = false): array
    {
        $session->loadMissing(['astrologerProfile.user']);
        $profile = $session->astrologerProfile;
        $isHost = $viewer !== null && $viewer->id === $session->user_id;
        $isModerator = $this->isModerator($viewer);
        $restriction = $this->activeRestriction($session, $viewer);

        return [
            'id' => $session->id,
            'uuid' => $session->uuid,
            'title' => $session->title,
            'description' => $session->description,
            'category' => $session->category,
            'language' => $session->language,
            'cover_image' => $session->cover_image,
            'status' => $session->status,
            'scheduled_at' => $session->scheduled_at?->toIso8601String(),
            'started_at' => $session->started_at?->toIso8601String(),
            'ended_at' => $session->ended_at?->toIso8601String(),
            'viewer_count' => $this->currentViewerCount($session),
            'peak_viewers' => $session->peak_viewers,
            'total_viewers' => $session->total_viewers,
            'slow_mode_seconds' => $session->slow_mode_seconds,
            'agora_configured' => $this->config->agoraConfigured(),
            'replay_available' => $session->status === LiveSession::ENDED && $session->replay_url !== null,
            'replay_visibility' => $session->replay_visibility,
            'replay_url' => $withReplayUrl ? $session->replay_url : null,
            'host' => [
                'astrologer_profile_id' => $profile?->id,
                'user_id' => $session->user_id,
                'display_name' => $profile?->display_name,
                'slug' => $profile?->slug,
                'avatar_url' => $profile?->user?->avatarUrl(),
            ],
            'is_host' => $isHost,
            'restriction' => $restriction ? [
                'type' => $restriction->type,
                'reason' => $restriction->reason,
                'expires_at' => $restriction->expires_at?->toIso8601String(),
            ] : null,
            'can' => [
                'chat' => $viewer !== null && $session->isLive() && $restriction === null,
                'gift' => $viewer !== null && $session->isLive() && ! $isHost && $restriction?->type !== LiveBan::BAN,
                'go_live' => $isHost && $session->status === LiveSession::SCHEDULED,
                'end' => ($isHost || $isModerator) && $session->isLive(),
                'cancel' => ($isHost || $isModerator) && $session->status === LiveSession::SCHEDULED,
                'moderate' => $isHost || $isModerator,
                'attach_replay' => ($isHost || $isModerator) && $session->status === LiveSession::ENDED,
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function message(LiveChatMessage $message): array
    {
        $message->loadMissing('user');

        return [
            'id' => $message->id,
            'live_session_id' => $message->live_session_id,
            'user_id' => $message->user_id,
            'user_name' => $message->user?->name,
            'body' => $message->is_deleted ? null : $message->body,
            'is_deleted' => $message->is_deleted,
            'created_at' => $message->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function gift(Gift $gift): array
    {
        return [
            'id' => $gift->id,
            'slug' => $gift->slug,
            'name' => $gift->localizedName(),
            'name_en' => $gift->name_en,
            'name_ne' => $gift->name_ne,
            'name_hi' => $gift->name_hi,
            'icon' => $gift->icon,
            'color' => $gift->color,
            'price_paisa' => $gift->price_paisa,
            'animation' => $gift->animation,
            'is_active' => $gift->is_active,
            'sort_order' => $gift->sort_order,
        ];
    }

    /** @return array<string, mixed> */
    public function giftTransaction(GiftTransaction $txn): array
    {
        $txn->loadMissing(['gift', 'sender', 'astrologerProfile']);

        return [
            'id' => $txn->id,
            'uuid' => $txn->uuid,
            'gift' => $txn->gift ? $this->gift($txn->gift) : null,
            'sender_id' => $txn->sender_id,
            'sender_name' => $txn->sender?->name,
            'astrologer_profile_id' => $txn->astrologer_profile_id,
            'astrologer_name' => $txn->astrologerProfile?->display_name,
            'live_session_id' => $txn->live_session_id,
            'price_paisa' => $txn->price_snapshot_paisa,
            'commission_paisa' => $txn->commission_paisa,
            'astrologer_amount_paisa' => $txn->astrologer_amount_paisa,
            'status' => $txn->status,
            'created_at' => $txn->created_at?->toIso8601String(),
        ];
    }
}
