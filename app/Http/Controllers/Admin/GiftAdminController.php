<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Live\Http\Requests\StoreGiftRequest;
use App\Modules\Live\Models\Gift;
use App\Modules\Live\Models\GiftTransaction;
use App\Modules\Live\Services\GiftService;
use App\Modules\Live\Services\LivePresenter;
use App\Modules\Live\Support\LiveConfig;
use App\Modules\Live\Support\RespondsToLiveActions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin gift catalog CRUD + commission setting + transactions report.
 * Routes guard with gifts.admin.view / gifts.admin.update; all
 * mutations audit-logged in GiftService.
 */
class GiftAdminController extends Controller
{
    use RespondsToLiveActions;

    public function __construct(
        private readonly GiftService $gifts,
        private readonly LivePresenter $presenter,
        private readonly LiveConfig $config,
    ) {}

    public function index(Request $request): Response
    {
        $paginator = $this->transactions($request)->paginate(20)->withQueryString();

        return Inertia::render('Admin/Gifts/Index', [
            'gifts' => $this->gifts->catalog(activeOnly: false),
            'commission_percent' => $this->config->giftCommissionPercent(),
            'transactions' => collect($paginator->items())
                ->map(fn (GiftTransaction $t) => $this->presenter->giftTransaction($t))->all(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'totals' => $this->gifts->reportTotals(),
            'filters' => ['status' => $request->query('status')],
        ]);
    }

    public function store(StoreGiftRequest $request): JsonResponse|RedirectResponse
    {
        return $this->liveAction($request, fn () => [
            'gift' => $this->presenter->gift(
                $this->gifts->createGift($request->user(), $this->giftData($request)),
            ),
        ], __('app.gifts.admin_created'), status: 201);
    }

    public function update(StoreGiftRequest $request, Gift $gift): JsonResponse|RedirectResponse
    {
        return $this->liveAction($request, fn () => [
            'gift' => $this->presenter->gift(
                $this->gifts->updateGift($request->user(), $gift, $this->giftData($request)),
            ),
        ], __('app.gifts.admin_updated'));
    }

    public function destroy(Request $request, Gift $gift): JsonResponse|RedirectResponse
    {
        return $this->liveAction($request, fn () => [
            'result' => $this->gifts->deleteGift($request->user(), $gift),
        ], __('app.gifts.admin_deleted'));
    }

    public function updateCommission(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validate(['commission_percent' => ['required', 'numeric', 'min:0', 'max:100']]);

        return $this->liveAction($request, fn () => [
            'commission_percent' => $this->gifts->updateCommissionPercent(
                $request->user(), (float) $data['commission_percent'],
            ),
        ], __('app.gifts.commission_updated'));
    }

    /** Shared transactions query for web + API admin. */
    public function transactions(Request $request)
    {
        return GiftTransaction::query()
            ->with(['gift', 'sender', 'astrologerProfile'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('astrologer_profile_id'), fn ($q, $id) => $q->where('astrologer_profile_id', $id))
            ->latest('id');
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
