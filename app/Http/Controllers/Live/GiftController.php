<?php

namespace App\Http\Controllers\Live;

use App\Http\Controllers\Controller;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Live\Http\Requests\SendGiftRequest;
use App\Modules\Live\Models\Gift;
use App\Modules\Live\Models\GiftTransaction;
use App\Modules\Live\Services\GiftService;
use App\Modules\Live\Services\LivePresenter;
use App\Modules\Live\Services\LiveSessionService;
use App\Modules\Live\Support\RespondsToLiveActions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Gift catalog, profile gifts (outside a live room) and gift history. */
class GiftController extends Controller
{
    use RespondsToLiveActions;

    public function __construct(
        private readonly GiftService $gifts,
        private readonly LivePresenter $presenter,
        private readonly LiveSessionService $sessions,
    ) {}

    public function catalog(): JsonResponse
    {
        return response()->json(['success' => true, 'data' => ['gifts' => $this->gifts->catalog()]]);
    }

    /** Send a gift from an astrologer's public profile (no live session). */
    public function sendToProfile(SendGiftRequest $request, string $slug): JsonResponse|RedirectResponse
    {
        $profile = AstrologerProfile::query()->where('slug', $slug)->firstOrFail();

        return $this->liveAction($request, function () use ($request, $profile) {
            $gift = Gift::query()->findOrFail($request->validated('gift_id'));
            $txn = $this->gifts->send(
                $request->user(), $gift, $profile, null,
                $request->validated('idempotency_key'),
            );

            return ['gift_transaction' => $this->presenter->giftTransaction($txn)];
        }, __('app.gifts.sent'), status: 201);
    }

    /** Sender history + (for astrologers) gifts received. */
    public function history(Request $request): Response
    {
        $user = $request->user();
        $sent = GiftTransaction::query()
            ->with(['gift', 'sender', 'astrologerProfile'])
            ->where('sender_id', $user->id)
            ->latest('id')->paginate(15, ['*'], 'sent_page')->withQueryString();

        $profile = AstrologerProfile::query()->where('user_id', $user->id)->first();
        $received = $profile === null ? null : GiftTransaction::query()
            ->with(['gift', 'sender', 'astrologerProfile'])
            ->where('astrologer_profile_id', $profile->id)
            ->latest('id')->paginate(15, ['*'], 'received_page')->withQueryString();

        $page = fn ($p) => $p === null ? null : [
            'items' => collect($p->items())
                ->map(fn (GiftTransaction $t) => $this->presenter->giftTransaction($t))->all(),
            'pagination' => [
                'current_page' => $p->currentPage(), 'last_page' => $p->lastPage(),
                'per_page' => $p->perPage(), 'total' => $p->total(),
            ],
        ];

        return Inertia::render('Live/GiftHistory', [
            'sent' => $page($sent),
            'received' => $page($received),
            'gifts' => $this->gifts->catalog(),
        ]);
    }
}
