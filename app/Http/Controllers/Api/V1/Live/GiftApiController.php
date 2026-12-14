<?php

namespace App\Http\Controllers\Api\V1\Live;

use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Live\Http\Requests\SendGiftRequest;
use App\Modules\Live\Models\Gift;
use App\Modules\Live\Models\GiftTransaction;
use App\Modules\Live\Services\GiftService;
use App\Modules\Live\Services\LivePresenter;
use App\Modules\Live\Support\RespondsToLiveActions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** API v1 gifts: catalog, profile gift, sender/received history. */
class GiftApiController extends ApiController
{
    use RespondsToLiveActions;

    public function __construct(
        private readonly GiftService $gifts,
        private readonly LivePresenter $presenter,
    ) {}

    public function catalog(): JsonResponse
    {
        return $this->success(['gifts' => $this->gifts->catalog()]);
    }

    public function sendToProfile(SendGiftRequest $request, string $slug): JsonResponse
    {
        $profile = AstrologerProfile::query()->where('slug', $slug)->firstOrFail();

        return $this->liveJson($request, function () use ($request, $profile) {
            $gift = Gift::query()->findOrFail($request->validated('gift_id'));
            $txn = $this->gifts->send(
                $request->user('sanctum') ?? $request->user(), $gift, $profile, null,
                $request->validated('idempotency_key'),
            );

            return ['gift_transaction' => $this->presenter->giftTransaction($txn)];
        }, 201);
    }

    public function sentHistory(Request $request): JsonResponse
    {
        $user = $request->user('sanctum') ?? $request->user();
        $paginator = GiftTransaction::query()
            ->with(['gift', 'sender', 'astrologerProfile'])
            ->where('sender_id', $user->id)
            ->latest('id')->paginate($this->perPage($request));

        return $this->success([
            'items' => collect($paginator->items())
                ->map(fn (GiftTransaction $t) => $this->presenter->giftTransaction($t))->all(),
            'pagination' => $this->pagination($paginator),
        ]);
    }

    public function receivedHistory(Request $request): JsonResponse
    {
        $user = $request->user('sanctum') ?? $request->user();
        $profile = AstrologerProfile::query()->where('user_id', $user->id)->first();
        if ($profile === null) {
            return $this->success(['items' => [], 'pagination' => null]);
        }
        $paginator = GiftTransaction::query()
            ->with(['gift', 'sender', 'astrologerProfile'])
            ->where('astrologer_profile_id', $profile->id)
            ->latest('id')->paginate($this->perPage($request));

        return $this->success([
            'items' => collect($paginator->items())
                ->map(fn (GiftTransaction $t) => $this->presenter->giftTransaction($t))->all(),
            'pagination' => $this->pagination($paginator),
        ]);
    }
}
