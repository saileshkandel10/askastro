<?php

namespace App\Http\Controllers\Api\V1\Live;

use App\Http\Controllers\Admin\LiveAdminController;
use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Live\Models\LiveChatMessage;
use App\Modules\Live\Models\LiveSession;
use App\Modules\Live\Services\GiftService;
use App\Modules\Live\Services\LiveChatService;
use App\Modules\Live\Services\LivePresenter;
use App\Modules\Live\Services\LiveSessionService;
use App\Modules\Live\Support\RespondsToLiveActions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** API v1 admin live oversight (parity with /admin/live). */
class AdminLiveApiController extends ApiController
{
    use RespondsToLiveActions;

    public function __construct(
        private readonly LiveSessionService $sessions,
        private readonly LiveChatService $chat,
        private readonly GiftService $gifts,
        private readonly LivePresenter $presenter,
        private readonly LiveAdminController $web,
    ) {}

    private function user(Request $request)
    {
        return $request->user('sanctum') ?? $request->user();
    }

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->web->filtered($request)->paginate($this->perPage($request));

        return $this->success([
            'sessions' => collect($paginator->items())
                ->map(fn (LiveSession $s) => $this->presenter->session($s, $this->user($request)))->all(),
            'pagination' => $this->pagination($paginator),
            'stats' => $this->sessions->stats(),
        ]);
    }

    public function show(Request $request, LiveSession $live): JsonResponse
    {
        $messages = $live->messages()->with('user')->latest('id')->limit(100)->get()->reverse()->values();

        return $this->success([
            'session' => $this->presenter->session($live, $this->user($request), withReplayUrl: true),
            'messages' => $messages->map(fn (LiveChatMessage $m) => $this->presenter->message($m))->all(),
            'recent_gifts' => $this->gifts->recentForSession($live, limit: 50),
        ]);
    }

    public function forceEnd(Request $request, LiveSession $live): JsonResponse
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

    public function deleteMessage(Request $request, LiveSession $live, LiveChatMessage $message): JsonResponse
    {
        return $this->liveJson($request, fn () => [
            'message' => $this->presenter->message(
                $this->chat->deleteMessage($this->user($request), $live, $message),
            ),
        ]);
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
}
