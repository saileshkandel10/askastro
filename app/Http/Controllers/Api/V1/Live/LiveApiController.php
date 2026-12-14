<?php

namespace App\Http\Controllers\Api\V1\Live;

use App\Http\Controllers\Api\V1\ApiController;
use App\Models\User;
use App\Modules\Live\Http\Requests\SendGiftRequest;
use App\Modules\Live\Http\Requests\StoreLiveSessionRequest;
use App\Modules\Live\Models\Gift;
use App\Modules\Live\Models\LiveChatMessage;
use App\Modules\Live\Models\LiveSession;
use App\Modules\Live\Services\GiftService;
use App\Modules\Live\Services\LiveChatService;
use App\Modules\Live\Services\LivePresenter;
use App\Modules\Live\Services\LiveSessionService;
use App\Modules\Live\Services\LiveTokenService;
use App\Modules\Live\Services\LiveViewerService;
use App\Modules\Live\Support\LiveConfig;
use App\Modules\Live\Support\RespondsToLiveActions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** API v1 parity for live streaming (Flutter-ready). Public listing/room/state; auth for hosting, chat and gifts. */
class LiveApiController extends ApiController
{
    use RespondsToLiveActions;

    public function __construct(
        private readonly LiveSessionService $sessions,
        private readonly LiveViewerService $viewers,
        private readonly LiveChatService $chat,
        private readonly LiveTokenService $tokens,
        private readonly GiftService $gifts,
        private readonly LivePresenter $presenter,
        private readonly LiveConfig $config,
    ) {}

    private function user(Request $request): ?User
    {
        return $request->user('sanctum') ?? $request->user();
    }

    public function index(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $map = fn ($sessions) => $sessions
            ->map(fn (LiveSession $s) => $this->presenter->session($s, $user))->all();

        return $this->success([
            'live_now' => $map(LiveSession::query()->with('astrologerProfile.user')->liveNow()->limit(24)->get()),
            'upcoming' => $map(LiveSession::query()->with('astrologerProfile.user')->upcoming()->limit(24)->get()),
            'replays' => $map(LiveSession::query()->with('astrologerProfile.user')
                ->where('status', LiveSession::ENDED)->whereNotNull('replay_url')
                ->where('replay_visibility', 'public')->latest('ended_at')->limit(12)->get()),
        ]);
    }

    public function show(Request $request, LiveSession $live): JsonResponse
    {
        $history = $this->chat->list($live);

        return $this->success([
            'session' => $this->presenter->session($live, $this->user($request)),
            'messages' => $history['messages'],
            'messages_cursor' => $history['next_cursor'],
            'gifts' => $this->gifts->catalog(),
            'recent_gifts' => $this->gifts->recentForSession($live),
        ]);
    }

    public function store(StoreLiveSessionRequest $request): JsonResponse
    {
        return $this->liveJson($request, fn () => $this->presenter->session(
            $this->sessions->create($this->user($request), $request->validated()),
            $this->user($request),
        ), 201);
    }

    public function mySessions(Request $request): JsonResponse
    {
        $user = $this->user($request);

        return $this->liveJson($request, function () use ($request, $user) {
            $profile = $this->sessions->assertCanHost($user);
            $paginator = LiveSession::query()->with('astrologerProfile.user')
                ->where('astrologer_profile_id', $profile->id)
                ->latest('id')->paginate($this->perPage($request));

            return [
                'sessions' => collect($paginator->items())
                    ->map(fn (LiveSession $s) => $this->presenter->session($s, $user))->all(),
                'pagination' => $this->pagination($paginator),
            ];
        });
    }

    public function update(StoreLiveSessionRequest $request, LiveSession $live): JsonResponse
    {
        return $this->liveJson($request, fn () => $this->presenter->session(
            $this->sessions->update($this->user($request), $live, $request->validated()),
            $this->user($request),
        ));
    }

    public function goLive(Request $request, LiveSession $live): JsonResponse
    {
        return $this->liveJson($request, fn () => $this->presenter->session(
            $this->sessions->goLive($this->user($request), $live), $this->user($request),
        ));
    }

    public function end(Request $request, LiveSession $live): JsonResponse
    {
        return $this->liveJson($request, fn () => $this->presenter->session(
            $this->sessions->end($this->user($request), $live), $this->user($request),
        ));
    }

    public function cancel(Request $request, LiveSession $live): JsonResponse
    {
        return $this->liveJson($request, fn () => $this->presenter->session(
            $this->sessions->cancel($this->user($request), $live), $this->user($request),
        ));
    }

    public function slowMode(Request $request, LiveSession $live): JsonResponse
    {
        $data = $request->validate([
            'slow_mode_seconds' => ['required', 'integer', 'min:0', 'max:'.$this->config->chatSlowModeMaxSeconds()],
        ]);

        return $this->liveJson($request, fn () => $this->presenter->session(
            $this->sessions->setSlowMode($this->user($request), $live, (int) $data['slow_mode_seconds']),
            $this->user($request),
        ));
    }

    public function attachReplay(Request $request, LiveSession $live): JsonResponse
    {
        $data = $request->validate([
            'replay_url' => ['required', 'url', 'max:1000'],
            'replay_visibility' => ['required', Rule::in(LiveSession::REPLAY_VISIBILITIES)],
        ]);

        return $this->liveJson($request, fn () => $this->presenter->session(
            $this->sessions->attachReplay($this->user($request), $live, $data['replay_url'], $data['replay_visibility']),
            $this->user($request),
        ));
    }

    public function replay(Request $request, LiveSession $live): JsonResponse
    {
        $user = $this->user($request);
        $authorized = $this->sessions->canWatchReplay($user, $live);

        return $this->success([
            'session' => $this->presenter->session($live, $user, withReplayUrl: $authorized),
            'replay_authorized' => $authorized,
        ]);
    }

    public function join(Request $request, LiveSession $live): JsonResponse
    {
        $data = $request->validate(['guest_token' => ['nullable', 'string', 'max:128']]);

        return $this->liveJson($request, function () use ($request, $live, $data) {
            $result = $this->viewers->join($live, $this->user($request), $data['guest_token'] ?? null);

            return [
                'viewer_count' => $result['viewer_count'],
                'guest_token' => $result['guest_token'],
                'session' => $this->presenter->session($live->refresh(), $this->user($request)),
            ];
        });
    }

    public function heartbeat(Request $request, LiveSession $live): JsonResponse
    {
        $data = $request->validate(['guest_token' => ['nullable', 'string', 'max:128']]);

        return $this->liveJson($request, fn () => $this->viewers->heartbeat(
            $live, $this->user($request), $data['guest_token'] ?? null,
        ));
    }

    public function leave(Request $request, LiveSession $live): JsonResponse
    {
        $data = $request->validate(['guest_token' => ['nullable', 'string', 'max:128']]);

        return $this->liveJson($request, fn () => $this->viewers->leave(
            $live, $this->user($request), $data['guest_token'] ?? null,
        ));
    }

    public function state(Request $request, LiveSession $live): JsonResponse
    {
        $after = $request->query('after_message_id');
        $afterGift = $request->query('after_gift_id');

        return $this->liveJson($request, function () use ($request, $live, $after, $afterGift) {
            $chat = $this->chat->list($live, $after !== null ? (int) $after : null);

            return [
                'session' => $this->presenter->session($live->refresh(), $this->user($request)),
                'messages' => $chat['messages'],
                'messages_cursor' => $chat['next_cursor'],
                'recent_gifts' => $this->gifts->recentForSession(
                    $live, $afterGift !== null ? (int) $afterGift : null,
                ),
            ];
        });
    }

    public function messages(Request $request, LiveSession $live): JsonResponse
    {
        $after = $request->query('after_id');

        return $this->liveJson($request, fn () => $this->chat->list(
            $live, $after !== null ? (int) $after : null,
            (int) $request->query('limit', 50),
        ));
    }

    public function storeMessage(Request $request, LiveSession $live): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'min:1', 'max:1000']]);

        return $this->liveJson($request, fn () => [
            'message' => $this->presenter->message(
                $this->chat->post($this->user($request), $live, $data['body']),
            ),
        ], 201);
    }

    public function deleteMessage(Request $request, LiveSession $live, LiveChatMessage $message): JsonResponse
    {
        return $this->liveJson($request, fn () => [
            'message' => $this->presenter->message(
                $this->chat->deleteMessage($this->user($request), $live, $message),
            ),
        ]);
    }

    public function restrict(Request $request, LiveSession $live): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'type' => ['required', Rule::in(['mute', 'ban'])],
            'reason' => ['nullable', 'string', 'max:255'],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:10080'],
        ]);
        $target = User::query()->findOrFail($data['user_id']);

        return $this->liveJson($request, function () use ($request, $live, $target, $data) {
            $ban = $this->chat->restrict(
                $this->user($request), $live, $target, $data['type'],
                $data['reason'] ?? null, $data['duration_minutes'] ?? null,
            );

            return ['restriction' => [
                'user_id' => $ban->user_id, 'type' => $ban->type,
                'reason' => $ban->reason,
                'expires_at' => $ban->expires_at?->toIso8601String(),
            ]];
        });
    }

    public function unrestrict(Request $request, LiveSession $live): JsonResponse
    {
        $data = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);
        $target = User::query()->findOrFail($data['user_id']);

        return $this->liveJson($request, function () use ($request, $live, $target) {
            $this->chat->unrestrict($this->user($request), $live, $target);

            return ['user_id' => $target->id];
        });
    }

    public function token(Request $request, LiveSession $live): JsonResponse
    {
        $data = $request->validate(['guest_token' => ['nullable', 'string', 'max:128']]);

        return $this->liveJson($request, fn () => $this->tokens->issue(
            $this->user($request), $live, $data['guest_token'] ?? null,
        ));
    }

    public function sendGift(SendGiftRequest $request, LiveSession $live): JsonResponse
    {
        return $this->liveJson($request, function () use ($request, $live) {
            $gift = Gift::query()->findOrFail($request->validated('gift_id'));
            $txn = $this->gifts->send(
                $this->user($request), $gift, $live->astrologerProfile()->firstOrFail(),
                $live, $request->validated('idempotency_key'),
            );

            return ['gift_transaction' => $this->presenter->giftTransaction($txn)];
        }, 201);
    }

    /** Live badge for an astrologer profile (listing/detail integration). */
    public function badge(Request $request, int $astrologerProfileId): JsonResponse
    {
        return $this->success([
            'badge' => $this->sessions->liveBadgeForProfile($astrologerProfileId),
        ]);
    }
}
