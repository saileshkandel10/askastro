<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Live\Models\LiveChatMessage;
use App\Modules\Live\Models\LiveSession;
use App\Modules\Live\Services\GiftService;
use App\Modules\Live\Services\LiveChatService;
use App\Modules\Live\Services\LivePresenter;
use App\Modules\Live\Services\LiveSessionService;
use App\Modules\Live\Support\RespondsToLiveActions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin live oversight: list/filter, stats, force-end, cancel,
 * chat moderation, replay attach. Routes guard with
 * live.admin.view / live.admin.update / live.moderate; mutations are
 * audit-logged in the services.
 */
class LiveAdminController extends Controller
{
    use RespondsToLiveActions;

    public function __construct(
        private readonly LiveSessionService $sessions,
        private readonly LiveChatService $chat,
        private readonly GiftService $gifts,
        private readonly LivePresenter $presenter,
    ) {}

    public function index(Request $request): Response
    {
        $paginator = $this->filtered($request)->paginate(15)->withQueryString();

        return Inertia::render('Admin/Live/Index', [
            'sessions' => collect($paginator->items())
                ->map(fn (LiveSession $s) => $this->presenter->session($s, $request->user()))->all(),
            'pagination' => $this->pagination($paginator),
            'filters' => [
                'status' => $request->query('status'),
                'search' => $request->query('search'),
            ],
            'stats' => $this->sessions->stats(),
        ]);
    }

    public function show(Request $request, LiveSession $live): Response
    {
        $messages = $live->messages()->with('user')->latest('id')->limit(100)->get()->reverse()->values();

        return Inertia::render('Admin/Live/Show', [
            'session' => $this->presenter->session($live, $request->user(), withReplayUrl: true),
            'messages' => $messages->map(fn (LiveChatMessage $m) => $this->presenter->message($m))->all(),
            'recent_gifts' => $this->gifts->recentForSession($live, limit: 50),
            'bans' => $live->bans()->with('user')->latest('id')->get()->map(fn ($ban) => [
                'id' => $ban->id, 'user_id' => $ban->user_id,
                'user_name' => $ban->user?->name, 'type' => $ban->type,
                'reason' => $ban->reason,
                'expires_at' => $ban->expires_at?->toIso8601String(),
                'active' => $ban->isActive(),
            ])->all(),
        ]);
    }

    public function forceEnd(Request $request, LiveSession $live): JsonResponse|RedirectResponse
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

    public function deleteMessage(Request $request, LiveSession $live, LiveChatMessage $message): JsonResponse|RedirectResponse
    {
        return $this->liveAction($request, fn () => [
            'message' => $this->presenter->message(
                $this->chat->deleteMessage($request->user(), $live, $message),
            ),
        ], __('app.live.message_deleted'));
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

    /** Shared list query for web + API admin. */
    public function filtered(Request $request)
    {
        return LiveSession::query()
            ->with('astrologerProfile.user')
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('search'), fn ($q, $term) => $q->where(function ($q) use ($term) {
                $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], trim($term)).'%';
                $q->where('title', 'like', $like)
                    ->orWhereHas('astrologerProfile', fn ($q) => $q->where('display_name', 'like', $like));
            }))
            ->latest('id');
    }

    /** @return array<string, int> */
    protected function pagination($paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ];
    }
}
