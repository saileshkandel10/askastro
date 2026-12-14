<?php

namespace App\Modules\Live\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Live\Events\LiveChatMessageSent;
use App\Modules\Live\Exceptions\LiveStateException;
use App\Modules\Live\Models\LiveBan;
use App\Modules\Live\Models\LiveChatMessage;
use App\Modules\Live\Models\LiveSession;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Live room chat: auth-only posting, mute/ban enforcement, per-session
 * slow mode, cursor polling (always works) + Reverb broadcast
 * (best-effort enhancement). Deleted messages keep their row with the
 * body masked by the presenter.
 */
class LiveChatService
{
    public function __construct(
        private readonly LivePresenter $presenter,
        private readonly AuditLogger $audit,
    ) {}

    public function post(User $user, LiveSession $session, string $body): LiveChatMessage
    {
        if (! $session->isLive()) {
            throw new LiveStateException(__('app.live.chat_closed'));
        }
        $restriction = $this->presenter->activeRestriction($session, $user);
        if ($restriction !== null) {
            throw new AuthorizationException(
                $restriction->type === LiveBan::BAN
                    ? __('app.live.banned_from_room')
                    : __('app.live.muted_in_room'),
            );
        }
        $this->assertSlowMode($user, $session);

        $message = LiveChatMessage::create([
            'live_session_id' => $session->id,
            'user_id' => $user->id,
            'body' => trim($body),
        ]);

        try {
            event(new LiveChatMessageSent($message));
        } catch (\Throwable $e) {
            Log::warning('Live chat broadcast failed', ['error' => $e->getMessage()]);
        }

        return $message;
    }

    /**
     * Cursor polling: messages after $afterId ascending; without a
     * cursor, the latest page (returned ascending for display).
     *
     * @return array{messages: list<array<string, mixed>>, next_cursor: ?int}
     */
    public function list(LiveSession $session, ?int $afterId = null, int $limit = 50): array
    {
        $limit = max(1, min($limit, 100));
        $query = LiveChatMessage::query()
            ->with('user')
            ->where('live_session_id', $session->id);

        if ($afterId !== null) {
            $messages = $query->where('id', '>', $afterId)->orderBy('id')->limit($limit)->get();
        } else {
            $messages = $query->orderByDesc('id')->limit($limit)->get()->reverse()->values();
        }

        return [
            'messages' => $messages->map(fn (LiveChatMessage $m) => $this->presenter->message($m))->all(),
            'next_cursor' => $messages->last()?->id,
        ];
    }

    public function deleteMessage(User $actor, LiveSession $session, LiveChatMessage $message): LiveChatMessage
    {
        if ($message->live_session_id !== $session->id) {
            throw new LiveStateException(__('app.live.message_not_in_session'));
        }
        $this->assertCanModerate($actor, $session);
        if (! $message->is_deleted) {
            $message->update(['is_deleted' => true, 'deleted_by' => $actor->id]);
            $this->audit->log('live.chat_message_deleted', $message, actor: $actor);
        }

        return $message->refresh();
    }

    /** Mute or ban a viewer (host or moderator). Re-moderating updates the row. */
    public function restrict(User $actor, LiveSession $session, User $target, string $type, ?string $reason = null, ?int $durationMinutes = null): LiveBan
    {
        $this->assertCanModerate($actor, $session);
        if ($target->id === $session->user_id || $target->id === $actor->id) {
            throw new ValidationException(__('app.live.cannot_moderate_host'));
        }

        $ban = LiveBan::query()->updateOrCreate(
            ['live_session_id' => $session->id, 'user_id' => $target->id],
            [
                'banned_by' => $actor->id,
                'type' => $type,
                'reason' => $reason,
                'expires_at' => $durationMinutes !== null && $durationMinutes > 0
                    ? now()->addMinutes($durationMinutes)
                    : null,
            ],
        );
        $this->audit->log('live.viewer_'.$type, $ban, [
            'new' => ['user_id' => $target->id, 'reason' => $reason],
        ], actor: $actor);

        return $ban;
    }

    public function unrestrict(User $actor, LiveSession $session, User $target): void
    {
        $this->assertCanModerate($actor, $session);
        LiveBan::query()
            ->where('live_session_id', $session->id)
            ->where('user_id', $target->id)
            ->delete();
        $this->audit->log('live.viewer_unrestricted', $session, [
            'new' => ['user_id' => $target->id],
        ], actor: $actor);
    }

    public function assertCanModerate(User $actor, LiveSession $session): void
    {
        if ($actor->id !== $session->user_id && ! $this->presenter->isModerator($actor)) {
            throw new AuthorizationException(__('app.live.not_moderator'));
        }
    }

    private function assertSlowMode(User $user, LiveSession $session): void
    {
        $slow = $session->slow_mode_seconds;
        if ($slow <= 0 || $user->id === $session->user_id || $this->presenter->isModerator($user)) {
            return;
        }
        $last = LiveChatMessage::query()
            ->where('live_session_id', $session->id)
            ->where('user_id', $user->id)
            ->latest('id')
            ->first();
        if ($last !== null && $last->created_at->gt(now()->subSeconds($slow))) {
            $retry = $slow - (int) $last->created_at->diffInSeconds(now());
            throw ValidationException::withMessages([
                'body' => __('app.live.slow_mode_wait', ['seconds' => max(1, $retry)]),
            ]);
        }
    }
}
