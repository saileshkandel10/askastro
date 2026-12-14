<?php

namespace App\Modules\Live\Services;

use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerFavorite;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Live\Events\LiveSessionStateChanged;
use App\Modules\Live\Exceptions\LiveStateException;
use App\Modules\Live\Models\GiftTransaction;
use App\Modules\Live\Models\LiveSession;
use App\Modules\Live\Notifications\LiveNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Live session lifecycle. Only approved + active astrologers may host;
 * only the host (or a moderator for force actions) drives transitions.
 * Favoriters get an in-app notification on schedule and on go-live.
 */
class LiveSessionService
{
    public function __construct(
        private readonly LivePresenter $presenter,
        private readonly AuditLogger $audit,
    ) {}

    /** Approved + active profile for a would-be host, or null. */
    public function hostProfile(User $user): ?AstrologerProfile
    {
        return AstrologerProfile::query()
            ->where('user_id', $user->id)
            ->where('status', 'approved')
            ->where('is_active', true)
            ->first();
    }

    public function assertCanHost(User $user): AstrologerProfile
    {
        $profile = $this->hostProfile($user);
        if ($profile === null) {
            throw new AuthorizationException(__('app.live.not_approved_host'));
        }

        return $profile;
    }

    /** @param array<string, mixed> $data validated input */
    public function create(User $host, array $data): LiveSession
    {
        $profile = $this->assertCanHost($host);
        $uuid = (string) Str::uuid();

        $session = LiveSession::create([
            'uuid' => $uuid,
            'astrologer_profile_id' => $profile->id,
            'user_id' => $host->id,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'category' => $data['category'] ?? null,
            'language' => $data['language'] ?? 'en',
            'cover_image' => $data['cover_image'] ?? null,
            'channel_name' => 'live_'.str_replace('-', '', $uuid),
            'status' => LiveSession::SCHEDULED,
            'scheduled_at' => $data['scheduled_at'] ?? null,
            'slow_mode_seconds' => (int) ($data['slow_mode_seconds'] ?? 0),
            'replay_visibility' => $data['replay_visibility'] ?? 'none',
        ]);

        $this->notifyFavoriters($session, 'live_scheduled');

        return $session;
    }

    /** @param array<string, mixed> $data validated input */
    public function update(User $actor, LiveSession $session, array $data): LiveSession
    {
        $this->assertOwner($actor, $session);
        if ($session->status !== LiveSession::SCHEDULED) {
            throw new LiveStateException(__('app.live.only_scheduled_editable'));
        }

        $session->fill(array_intersect_key($data, array_flip([
            'title', 'description', 'category', 'language', 'cover_image',
            'scheduled_at', 'slow_mode_seconds', 'replay_visibility',
        ])))->save();

        return $session->refresh();
    }

    public function goLive(User $actor, LiveSession $session): LiveSession
    {
        $this->assertOwner($actor, $session);
        // Re-check approval at go-live: a suspended astrologer must not stream.
        $this->assertCanHost($actor);
        if ($session->status !== LiveSession::SCHEDULED) {
            throw new LiveStateException(__('app.live.only_scheduled_can_go_live'));
        }

        $session->update(['status' => LiveSession::LIVE, 'started_at' => now()]);
        $this->broadcastState($session);
        $this->notifyFavoriters($session, 'live_started');

        return $session->refresh();
    }

    /** Host ends own stream; moderator (live.moderate / live.admin.update) force-ends. */
    public function end(User $actor, LiveSession $session): LiveSession
    {
        $isOwner = $actor->id === $session->user_id;
        if (! $isOwner && ! $this->presenter->isModerator($actor)) {
            throw new AuthorizationException(__('app.live.not_host'));
        }
        if (! $session->isLive()) {
            throw new LiveStateException(__('app.live.not_live'));
        }

        $session->update(['status' => LiveSession::ENDED, 'ended_at' => now()]);
        $session->viewers()->whereNull('left_at')->update(['left_at' => now()]);
        if (! $isOwner) {
            $this->audit->log('live.force_ended', $session, actor: $actor);
        }
        $this->broadcastState($session);

        return $session->refresh();
    }

    public function cancel(User $actor, LiveSession $session): LiveSession
    {
        $isOwner = $actor->id === $session->user_id;
        if (! $isOwner && ! $this->presenter->isModerator($actor)) {
            throw new AuthorizationException(__('app.live.not_host'));
        }
        if ($session->status !== LiveSession::SCHEDULED) {
            throw new LiveStateException(__('app.live.only_scheduled_cancellable'));
        }

        $session->update(['status' => LiveSession::CANCELLED, 'ended_at' => now()]);
        if (! $isOwner) {
            $this->audit->log('live.cancelled_by_admin', $session, actor: $actor);
        }
        $this->broadcastState($session);

        return $session->refresh();
    }

    public function setSlowMode(User $actor, LiveSession $session, int $seconds): LiveSession
    {
        $this->assertOwnerOrModerator($actor, $session);
        $session->update(['slow_mode_seconds' => max(0, $seconds)]);

        return $session->refresh();
    }

    /** Host/admin attaches a recording URL to an ended session. */
    public function attachReplay(User $actor, LiveSession $session, string $replayUrl, string $visibility, ?string $providerId = null): LiveSession
    {
        $this->assertOwnerOrModerator($actor, $session);
        if ($session->status !== LiveSession::ENDED) {
            throw new LiveStateException(__('app.live.replay_only_ended'));
        }

        $session->update([
            'replay_url' => $replayUrl,
            'replay_visibility' => $visibility,
            'recording_provider_id' => $providerId ?? $session->recording_provider_id,
        ]);
        $this->audit->log('live.replay_attached', $session, [
            'new' => ['replay_visibility' => $visibility],
        ], actor: $actor);

        return $session->refresh();
    }

    /**
     * Replay authorization: public = anyone; followers = favoriters +
     * host + moderators; none = host + moderators only. No replay_url
     * means no replay for anyone (honest unavailable state upstream).
     */
    public function canWatchReplay(?User $viewer, LiveSession $session): bool
    {
        if ($session->status !== LiveSession::ENDED || $session->replay_url === null) {
            return false;
        }
        if ($viewer !== null && ($viewer->id === $session->user_id || $this->presenter->isModerator($viewer))) {
            return true;
        }

        return match ($session->replay_visibility) {
            'public' => true,
            'followers' => $viewer !== null && AstrologerFavorite::query()
                ->where('user_id', $viewer->id)
                ->where('astrologer_profile_id', $session->astrologer_profile_id)
                ->exists(),
            default => false,
        };
    }

    /**
     * Live badge for astrologer profile/listing pages (integration
     * point: merge into AstrologerPresenter output — see integration doc).
     *
     * @return array{is_live: bool, live_session_id: int, title: string, viewer_count: int, url: string}|null
     */
    public function liveBadgeForProfile(int $astrologerProfileId): ?array
    {
        $session = LiveSession::query()
            ->where('astrologer_profile_id', $astrologerProfileId)
            ->where('status', LiveSession::LIVE)
            ->latest('started_at')
            ->first();

        return $session === null ? null : $this->badge($session);
    }

    /**
     * @param  list<int>  $astrologerProfileIds
     * @return array<int, array{is_live: bool, live_session_id: int, title: string, viewer_count: int, url: string}>
     */
    public function liveBadgesForProfiles(array $astrologerProfileIds): array
    {
        return LiveSession::query()
            ->whereIn('astrologer_profile_id', $astrologerProfileIds)
            ->where('status', LiveSession::LIVE)
            ->latest('started_at')
            ->get()
            ->unique('astrologer_profile_id')
            ->mapWithKeys(fn (LiveSession $s) => [$s->astrologer_profile_id => $this->badge($s)])
            ->all();
    }

    /** @return array{is_live: bool, live_session_id: int, title: string, viewer_count: int, url: string} */
    private function badge(LiveSession $session): array
    {
        return [
            'is_live' => true,
            'live_session_id' => $session->id,
            'title' => $session->title,
            'viewer_count' => $this->presenter->currentViewerCount($session),
            'url' => '/live/'.$session->id,
        ];
    }

    /** @return array<string, int> admin dashboard stats */
    public function stats(): array
    {
        return [
            'sessions_total' => LiveSession::query()->count(),
            'live_now' => LiveSession::query()->where('status', LiveSession::LIVE)->count(),
            'scheduled' => LiveSession::query()->where('status', LiveSession::SCHEDULED)->count(),
            'viewers_now' => LiveSession::query()->where('status', LiveSession::LIVE)->get()
                ->sum(fn (LiveSession $s) => $this->presenter->currentViewerCount($s)),
            'gifts_revenue_paisa' => (int) GiftTransaction::query()->where('status', 'completed')->sum('price_snapshot_paisa'),
            'gifts_commission_paisa' => (int) GiftTransaction::query()->where('status', 'completed')->sum('commission_paisa'),
        ];
    }

    public function assertOwner(User $actor, LiveSession $session): void
    {
        if ($actor->id !== $session->user_id) {
            throw new AuthorizationException(__('app.live.not_host'));
        }
    }

    public function assertOwnerOrModerator(User $actor, LiveSession $session): void
    {
        if ($actor->id !== $session->user_id && ! $this->presenter->isModerator($actor)) {
            throw new AuthorizationException(__('app.live.not_host'));
        }
    }

    private function notifyFavoriters(LiveSession $session, string $key): void
    {
        $session->loadMissing('astrologerProfile');
        AstrologerFavorite::query()
            ->where('astrologer_profile_id', $session->astrologer_profile_id)
            ->where('user_id', '!=', $session->user_id)
            ->with('user')
            ->chunkById(200, function ($favorites) use ($session, $key) {
                foreach ($favorites as $favorite) {
                    $favorite->user?->notify(new LiveNotification($key, $session));
                }
            });
    }

    private function broadcastState(LiveSession $session): void
    {
        try {
            event(new LiveSessionStateChanged($session));
        } catch (\Throwable $e) {
            Log::warning('Live state broadcast failed', ['error' => $e->getMessage()]);
        }
    }
}
