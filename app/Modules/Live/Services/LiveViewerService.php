<?php

namespace App\Modules\Live\Services;

use App\Models\User;
use App\Modules\Live\Exceptions\LiveStateException;
use App\Modules\Live\Models\LiveBan;
use App\Modules\Live\Models\LiveSession;
use App\Modules\Live\Models\LiveViewer;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;

/**
 * Heartbeat-based viewer presence. A viewer counts while
 * last_heartbeat_at is within the configured window (default 45s)
 * and left_at is null. Guests are tracked by a server-issued
 * guest_token the client echoes back. Counts are always derived
 * from rows — never fabricated.
 */
class LiveViewerService
{
    public function __construct(private readonly LivePresenter $presenter) {}

    /**
     * @return array{viewer: LiveViewer, guest_token: ?string, viewer_count: int}
     */
    public function join(LiveSession $session, ?User $user, ?string $guestToken): array
    {
        $this->assertJoinable($session, $user);

        if ($user !== null) {
            $viewer = LiveViewer::query()->firstOrNew([
                'live_session_id' => $session->id, 'user_id' => $user->id,
            ]);
            $guestToken = null;
        } else {
            $guestToken = $guestToken !== null && $guestToken !== '' ? $guestToken : Str::random(48);
            $viewer = LiveViewer::query()->firstOrNew([
                'live_session_id' => $session->id, 'guest_token' => $guestToken,
            ]);
        }

        $isNew = ! $viewer->exists;
        $viewer->joined_at ??= now();
        $viewer->last_heartbeat_at = now();
        $viewer->left_at = null;
        $viewer->save();

        if ($isNew) {
            $session->increment('total_viewers');
            $session->refresh();
        }

        return [
            'viewer' => $viewer,
            'guest_token' => $guestToken,
            'viewer_count' => $this->refreshPeak($session),
        ];
    }

    /** @return array{viewer_count: int} */
    public function heartbeat(LiveSession $session, ?User $user, ?string $guestToken): array
    {
        // Heartbeat doubles as (re)join so a dropped client recovers.
        $result = $this->join($session, $user, $guestToken);

        return ['viewer_count' => $result['viewer_count'], 'guest_token' => $result['guest_token']];
    }

    /** @return array{viewer_count: int} */
    public function leave(LiveSession $session, ?User $user, ?string $guestToken): array
    {
        LiveViewer::query()
            ->where('live_session_id', $session->id)
            ->when($user !== null, fn ($q) => $q->where('user_id', $user->id))
            ->when($user === null, fn ($q) => $q->where('guest_token', $guestToken))
            ->whereNull('left_at')
            ->update(['left_at' => now()]);

        return ['viewer_count' => $this->presenter->currentViewerCount($session)];
    }

    public function currentCount(LiveSession $session): int
    {
        return $this->presenter->currentViewerCount($session);
    }

    private function refreshPeak(LiveSession $session): int
    {
        $count = $this->presenter->currentViewerCount($session);
        if ($count > $session->peak_viewers) {
            $session->update(['peak_viewers' => $count]);
        }

        return $count;
    }

    private function assertJoinable(LiveSession $session, ?User $user): void
    {
        if (! in_array($session->status, [LiveSession::SCHEDULED, LiveSession::LIVE], true)) {
            throw new LiveStateException(__('app.live.session_not_joinable'));
        }
        $restriction = $this->presenter->activeRestriction($session, $user);
        if ($restriction?->type === LiveBan::BAN) {
            throw new AuthorizationException(__('app.live.banned_from_room'));
        }
    }
}
