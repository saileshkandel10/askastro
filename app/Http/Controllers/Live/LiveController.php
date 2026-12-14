<?php

namespace App\Http\Controllers\Live;

use App\Http\Controllers\Controller;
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
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public live listing/room (guest-viewable) + host scheduling and
 * lifecycle + room XHR (join/heartbeat/chat/gifts/token). Chat and
 * gifts are auth-only (route middleware); video needs Agora config,
 * everything else works without it.
 */
class LiveController extends Controller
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

    public function index(Request $request): Response
    {
        $user = $request->user();
        $map = fn ($sessions) => $sessions
            ->map(fn (LiveSession $s) => $this->presenter->session($s, $user))->all();

        return Inertia::render('Live/Index', [
            'live_now' => $map(LiveSession::query()->with('astrologerProfile.user')->liveNow()->limit(24)->get()),
            'upcoming' => $map(LiveSession::query()->with('astrologerProfile.user')->upcoming()->limit(24)->get()),
            'replays' => $map(LiveSession::query()->with('astrologerProfile.user')
                ->where('status', LiveSession::ENDED)
                ->whereNotNull('replay_url')
                ->where('replay_visibility', 'public')
                ->latest('ended_at')->limit(12)->get()),
            'can_host' => $user !== null && $this->sessions->hostProfile($user) !== null,
        ]);
    }

    public function show(Request $request, LiveSession $live): Response
    {
        $user = $request->user();
        $history = $this->chat->list($live);

        return Inertia::render('Live/Show', [
            'session' => $this->presenter->session($live, $user),
            'messages' => $history['messages'],
            'messages_cursor' => $history['next_cursor'],
            'gifts' => $this->gifts->catalog(),
            'recent_gifts' => $this->gifts->recentForSession($live),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->sessions->assertCanHost($request->user());

        return Inertia::render('Live/Create', [
            'slow_mode_max_seconds' => $this->config->chatSlowModeMaxSeconds(),
        ]);
    }

    public function store(StoreLiveSessionRequest $request): JsonResponse|RedirectResponse
    {
        return $this->liveAction($request, function () use ($request) {
            $session = $this->sessions->create($request->user(), $request->validated());

            return $this->presenter->session($session, $request->user());
        }, __('app.live.scheduled'), fn (array $data) => '/live/'.$data['id'], 201);
    }

    /** Host's own sessions (scheduled/live/ended). */
    public function manage(Request $request): Response
    {
        $profile = $this->sessions->assertCanHost($request->user());
        $paginator = LiveSession::query()
            ->with('astrologerProfile.user')
            ->where('astrologer_profile_id', $profile->id)
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Live/Manage', [
            'sessions' => collect($paginator->items())
                ->map(fn (LiveSession $s) => $this->presenter->session($s, $request->user()))->all(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function update(StoreLiveSessionRequest $request, LiveSession $live): JsonResponse|RedirectResponse
    {
        return $this->liveAction($request, fn () => $this->presenter->session(
            $this->sessions->update($request->user(), $live, $request->validated()),
            $request->user(),
        ), __('app.live.updated'));
    }

    public function goLive(Request $request, LiveSession $live): JsonResponse|RedirectResponse
    {
        return $this->liveAction($request, fn () => $this->presenter->session(
            $this->sessions->goLive($request->user(), $live), $request->user(),
        ), __('app.live.now_live'));
    }

    public function end(Request $request, LiveSession $live): JsonResponse|RedirectResponse
    {
        return $this->liveAction($request, fn () => $this->presenter->session(
            $this->sessions->end($request->user(), $live), $request->user(),
        ), __('app.live.ended'));
    }

    public function cancel(Request $request, LiveSession $live): JsonResponse|RedirectResponse
    {
        return $this->liveAction($request, fn () => $this->presenter->session(
            $this->sessions->cancel($request->user(), $live), $request->user(),
        ), __('app.live.cancelled'));
    }

    public function slowMode(Request $request, LiveSession $live): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'slow_mode_seconds' => ['required', 'integer', 'min:0', 'max:'.$this->config->chatSlowModeMaxSeconds()],
        ]);

        return $this->liveAction($request, fn () => $this->presenter->session(
            $this->sessions->setSlowMode($request->user(), $live, (int) $data['slow_mode_seconds']),
            $request->user(),
        ), __('app.live.slow_mode_updated'));
    }

    public function attachReplay(Request $request, LiveSession $live): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'replay_url' => ['required', 'url', 'max:1000'],
            'replay_visibility' => ['required', Rule::in(LiveSession::REPLAY_VISIBILITIES)],
        ]);

        return $this->liveAction($request, fn () => $this->presenter->session(
            $this->sessions->attachReplay($request->user(), $live, $data['replay_url'], $data['replay_visibility']),
            $request->user(),
        ), __('app.live.replay_attached'));
    }

    /** Replay page: honest unavailable / not-authorized states, never a fake player. */
    public function replay(Request $request, LiveSession $live): Response
    {
        $user = $request->user();
        $authorized = $this->sessions->canWatchReplay($user, $live);

        return Inertia::render('Live/Replay', [
            'session' => $this->presenter->session($live, $user, withReplayUrl: $authorized),
            'replay_authorized' => $authorized,
        ]);
    }

    // ---- Room XHR (JSON envelope) ----

    public function join(Request $request, LiveSession $live): JsonResponse
    {
        $data = $request->validate(['guest_token' => ['nullable', 'string', 'max:128']]);

        return $this->liveJson($request, function () use ($request, $live, $data) {
            $result = $this->viewers->join($live, $request->user(), $data['guest_token'] ?? null);

            return [
                'viewer_count' => $result['viewer_count'],
                'guest_token' => $result['guest_token'],
                'session' => $this->presenter->session($live->refresh(), $request->user()),
            ];
        });
    }

    public function heartbeat(Request $request, LiveSession $live): JsonResponse
    {
        $data = $request->validate(['guest_token' => ['nullable', 'string', 'max:128']]);

        return $this->liveJson($request, fn () => $this->viewers->heartbeat(
            $live, $request->user(), $data['guest_token'] ?? null,
        ));
    }

    public function leave(Request $request, LiveSession $live): JsonResponse
    {
        $data = $request->validate(['guest_token' => ['nullable', 'string', 'max:128']]);

        return $this->liveJson($request, fn () => $this->viewers->leave(
            $live, $request->user(), $data['guest_token'] ?? null,
        ));
    }

    /** Polling payload: session state + viewer count + new chat + recent gifts. */
    public function state(Request $request, LiveSession $live): JsonResponse
    {
        $after = $request->query('after_message_id');
        $afterGift = $request->query('after_gift_id');

        return $this->liveJson($request, function () use ($request, $live, $after, $afterGift) {
            $chat = $this->chat->list($live, $after !== null ? (int) $after : null);

            return [
                'session' => $this->presenter->session($live->refresh(), $request->user()),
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
                $this->chat->post($request->user(), $live, $data['body']),
            ),
        ], 201);
    }

    public function deleteMessage(Request $request, LiveSession $live, LiveChatMessage $message): JsonResponse|RedirectResponse
    {
        return $this->liveAction($request, fn () => [
            'message' => $this->presenter->message(
                $this->chat->deleteMessage($request->user(), $live, $message),
            ),
        ], __('app.live.message_deleted'));
    }

    /** Host/moderator mute or ban: {user_id, type: mute|ban, reason?, duration_minutes?} */
    public function restrict(Request $request, LiveSession $live): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'type' => ['required', Rule::in(['mute', 'ban'])],
            'reason' => ['nullable', 'string', 'max:255'],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:10080'],
        ]);
        $target = User::query()->findOrFail($data['user_id']);

        return $this->liveAction($request, function () use ($request, $live, $target, $data) {
            $ban = $this->chat->restrict(
                $request->user(), $live, $target, $data['type'],
                $data['reason'] ?? null, $data['duration_minutes'] ?? null,
            );

            return ['restriction' => [
                'user_id' => $ban->user_id, 'type' => $ban->type,
                'reason' => $ban->reason,
                'expires_at' => $ban->expires_at?->toIso8601String(),
            ]];
        }, __('app.live.viewer_restricted'));
    }

    public function unrestrict(Request $request, LiveSession $live): JsonResponse|RedirectResponse
    {
        $data = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);
        $target = User::query()->findOrFail($data['user_id']);

        return $this->liveAction($request, function () use ($request, $live, $target) {
            $this->chat->unrestrict($request->user(), $live, $target);

            return ['user_id' => $target->id];
        }, __('app.live.viewer_unrestricted'));
    }

    /** Agora token: host publisher / viewer audience; 503 feature_unavailable when unconfigured. */
    public function token(Request $request, LiveSession $live): JsonResponse
    {
        $data = $request->validate(['guest_token' => ['nullable', 'string', 'max:128']]);

        return $this->liveJson($request, fn () => $this->tokens->issue(
            $request->user(), $live, $data['guest_token'] ?? null,
        ));
    }

    public function sendGift(SendGiftRequest $request, LiveSession $live): JsonResponse|RedirectResponse
    {
        return $this->liveAction($request, function () use ($request, $live) {
            $gift = Gift::query()->findOrFail($request->validated('gift_id'));
            $txn = $this->gifts->send(
                $request->user(), $gift, $live->astrologerProfile()->firstOrFail(),
                $live, $request->validated('idempotency_key'),
            );

            return ['gift_transaction' => $this->presenter->giftTransaction($txn)];
        }, __('app.gifts.sent'), status: 201);
    }
}
