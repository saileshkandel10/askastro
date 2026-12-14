<?php

namespace App\Http\Controllers\Api\V1\Live;

use App\Http\Controllers\Admin\GiftAdminController;
use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Live\Http\Requests\StoreGiftRequest;
use App\Modules\Live\Models\Gift;
use App\Modules\Live\Models\GiftTransaction;
use App\Modules\Live\Services\GiftService;
use App\Modules\Live\Services\LivePresenter;
use App\Modules\Live\Support\LiveConfig;
use App\Modules\Live\Support\RespondsToLiveActions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** API v1 admin gifts (parity with /admin/gifts). */
class AdminGiftApiController extends ApiController
{
    use RespondsToLiveActions;

    public function __construct(
        private readonly GiftService $gifts,
        private readonly LivePresenter $presenter,
        private readonly LiveConfig $config,
        private readonly GiftAdminController $web,
    ) {}

    private function user(Request $request)
    {
        return $request->user('sanctum') ?? $request->user();
    }

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->web->transactions($request)->paginate($this->perPage($request));

        return $this->success([
            'gifts' => $this->gifts->catalog(activeOnly: false),
            'commission_percent' => $this->config->giftCommissionPercent(),
            'transactions' => collect($paginator->items())
                ->map(fn (GiftTransaction $t) => $this->presenter->giftTransaction($t))->all(),
            'pagination' => $this->pagination($paginator),
            'totals' => $this->gifts->reportTotals(),
        ]);
    }

    public function store(StoreGiftRequest $request): JsonResponse
    {
        return $this->liveJson($request, fn () => [
            'gift' => $this->presenter->gift(
                $this->gifts->createGift($this->user($request), $this->giftData($request)),
            ),
        ], 201);
    }

    public function update(StoreGiftRequest $request, Gift $gift): JsonResponse
    {
        return $this->liveJson($request, fn () => [
            'gift' => $this->presenter->gift(
                $this->gifts->updateGift($this->user($request), $gift, $this->giftData($request)),
            ),
        ]);
    }

    public function destroy(Request $request, Gift $gift): JsonResponse
    {
        return $this->liveJson($request, fn () => [
            'result' => $this->gifts->deleteGift($this->user($request), $gift),
        ]);
    }

    public function updateCommission(Request $request): JsonResponse
    {
        $data = $request->validate(['commission_percent' => ['required', 'numeric', 'min:0', 'max:100']]);

        return $this->liveJson($request, fn () => [
            'commission_percent' => $this->gifts->updateCommissionPercent(
                $this->user($request), (float) $data['commission_percent'],
            ),
        ]);
    }

    /** @return array<string, mixed> */
    private function giftData(StoreGiftRequest $request): array
    {
        $data = $request->validated();
        $data['icon'] = $data['icon'] ?? 'gift';
        $data['animation'] = $data['animation'] ?? 'float';
        $data['is_active'] = $data['is_active'] ?? true;
        $data['sort_order'] = $data['sort_order'] ?? 0;

        return $data;
    }
}
