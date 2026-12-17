<?php

namespace App\Http\Controllers\Api\V1\Shop;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\Web\Shop\AdminShopController;
use App\Modules\Shop\Exceptions\ShopException;
use App\Modules\Shop\Models\Coupon;
use App\Modules\Shop\Models\ShopCategory;
use App\Modules\Shop\Models\ShopOrder;
use App\Modules\Shop\Models\ShopProduct;
use App\Modules\Shop\Models\ShopProductVariant;
use App\Modules\Shop\Models\ShopReturn;
use App\Modules\Shop\Models\ShopSubOrder;
use App\Modules\Shop\Models\ShopVendor;
use App\Modules\Shop\Services\ShopCatalogService;
use App\Modules\Shop\Services\ShopCouponService;
use App\Modules\Shop\Services\ShopOrderService;
use App\Modules\Shop\Services\ShopPresenter;
use App\Modules\Shop\Services\ShopValidation;
use App\Modules\Shop\Services\ShopVendorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** API v1 admin parity for AstroShop. */
class AdminShopApiController extends ApiController
{
    public function __construct(
        private readonly ShopVendorService $vendors,
        private readonly ShopCatalogService $catalog,
        private readonly ShopOrderService $orders,
        private readonly ShopCouponService $coupons,
        private readonly AdminShopController $web,
    ) {}

    public function reports(): JsonResponse
    {
        return $this->success(['reports' => AdminShopController::reports()]);
    }

    public function vendors(Request $request): JsonResponse
    {
        $page = ShopVendor::query()->with(['documents', 'user'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('id')->paginate($this->perPage($request));

        return $this->success([
            'vendors' => collect($page->items())->map(fn ($v) => ShopPresenter::vendor($v, admin: true))->all(),
            'pagination' => $this->pagination($page),
        ]);
    }

    public function reviewVendor(Request $request, ShopVendor $vendor): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:start_review,approve,needs_correction,reject,suspend,reactivate'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);
        $vendor = $this->vendors->review($request->user(), $vendor, $data['action'], $data['reason'] ?? null);

        return $this->success(['vendor' => ShopPresenter::vendor($vendor, admin: true)]);
    }

    public function vendorCommission(Request $request, ShopVendor $vendor): JsonResponse
    {
        $data = $request->validate(['commission_percent_bps' => ['nullable', 'integer', 'min:0', 'max:10000']]);
        $vendor = $this->vendors->setCommissionOverride($request->user(), $vendor, $data['commission_percent_bps'] ?? null);

        return $this->success(['vendor' => ShopPresenter::vendor($vendor, admin: true)]);
    }

    public function products(Request $request): JsonResponse
    {
        $page = ShopProduct::query()->with(['category', 'vendor', 'images', 'variants'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('id')->paginate($this->perPage($request));

        return $this->success([
            'products' => collect($page->items())->map(fn ($p) => ShopPresenter::product($p, manage: true))->all(),
            'pagination' => $this->pagination($page),
        ]);
    }

    public function moderateProduct(Request $request, ShopProduct $product): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:approve,reject,archive'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);
        $product = $this->catalog->moderateProduct($request->user(), $product, $data['action'], $data['reason'] ?? null);

        return $this->success(['product' => ShopPresenter::product($product, manage: true)]);
    }

    public function categories(): JsonResponse
    {
        return $this->success(['categories' => ShopCategory::query()->withCount('products')->orderBy('sort_order')->get()
            ->map(fn ($c) => ShopPresenter::category($c, admin: true))->all()]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $category = $this->catalog->saveCategory($request->user(), $request->validate(ShopValidation::category()));

        return $this->success(['category' => ShopPresenter::category($category, admin: true)], null, 201);
    }

    public function updateCategory(Request $request, ShopCategory $category): JsonResponse
    {
        $category = $this->catalog->saveCategory($request->user(), $request->validate(ShopValidation::category()), $category);

        return $this->success(['category' => ShopPresenter::category($category, admin: true)]);
    }

    public function destroyCategory(Request $request, ShopCategory $category): JsonResponse
    {
        $this->catalog->deleteCategory($request->user(), $category);

        return $this->success(null, __('app.shop.messages.category_deleted'));
    }

    public function orders(Request $request): JsonResponse
    {
        $page = ShopOrder::query()->with(['items', 'subOrders.vendor', 'subOrders.items', 'events', 'returns', 'customer', 'invoice'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('search'), fn ($q, $s) => $q->where('reference', 'like', '%'.$s.'%'))
            ->latest('id')->paginate($this->perPage($request));

        return $this->success([
            'orders' => collect($page->items())->map(fn ($o) => ShopPresenter::order($o, admin: true))->all(),
            'pagination' => $this->pagination($page),
        ]);
    }

    public function transitionSubOrder(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:processing,shipped,delivered,cancel'],
            'carrier' => ['nullable', 'string', 'max:120'],
            'tracking_number' => ['nullable', 'string', 'max:120'],
            'tracking_url' => ['nullable', 'url', 'max:1000'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);
        $subOrder = ShopSubOrder::query()->with(['items', 'vendor', 'order'])->where('uuid', $uuid)
            ->firstOr(fn () => throw new ShopException('shop_order_not_found', __('app.shop.errors.order_not_found'), 404));
        $subOrder = $data['action'] === 'cancel'
            ? $this->orders->cancelSubOrder($subOrder, $request->user(), $data['reason'] ?? null)
            : $this->orders->transitionSubOrder($subOrder, $request->user(), $data['action'], $data);

        return $this->success(['sub_order' => ShopPresenter::subOrder($subOrder, manage: true)]);
    }

    public function cancelOrder(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        $order = $this->orders->cancelByAdmin($this->order($uuid), $request->user(), $data['reason'] ?? null);

        return $this->success(['order' => ShopPresenter::order($order, admin: true)]);
    }

    public function refundOrder(Request $request, string $uuid): JsonResponse
    {
        $refund = $this->orders->adminRefund($this->order($uuid), $request->user(), $request->validate(ShopValidation::refund()));

        return $this->success(['refund' => [
            'id' => $refund->id, 'uuid' => $refund->uuid, 'amount_paisa' => $refund->amount_paisa,
            'breakdown' => $refund->breakdown,
        ]]);
    }

    public function collectCod(Request $request, string $uuid): JsonResponse
    {
        $order = $this->orders->markCodCollected($this->order($uuid), $request->user());

        return $this->success(['order' => ShopPresenter::order($order, admin: true)]);
    }

    public function returns(Request $request): JsonResponse
    {
        $page = ShopReturn::query()->with('order')
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('id')->paginate($this->perPage($request));

        return $this->success([
            'returns' => collect($page->items())->map(fn ($r) => ShopPresenter::returnRequest($r) + ['order_reference' => $r->order?->reference])->all(),
            'pagination' => $this->pagination($page),
        ]);
    }

    public function reviewReturn(Request $request, ShopReturn $return): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:approve,reject,received'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $return = $this->orders->reviewReturn($return, $request->user(), $data['action'], $data['note'] ?? null);

        return $this->success(['return' => ShopPresenter::returnRequest($return)]);
    }

    public function coupons(): JsonResponse
    {
        return $this->success(['coupons' => Coupon::query()->latest('id')->get()->map(fn ($c) => ShopPresenter::coupon($c))->all()]);
    }

    public function storeCoupon(Request $request): JsonResponse
    {
        $coupon = $this->coupons->saveCoupon($request->user(), $request->validate(ShopValidation::coupon()));

        return $this->success(['coupon' => ShopPresenter::coupon($coupon)], null, 201);
    }

    public function updateCoupon(Request $request, Coupon $coupon): JsonResponse
    {
        $coupon = $this->coupons->saveCoupon($request->user(), $request->validate(ShopValidation::coupon($coupon->id)), $coupon);

        return $this->success(['coupon' => ShopPresenter::coupon($coupon)]);
    }

    public function destroyCoupon(Request $request, Coupon $coupon): JsonResponse
    {
        $this->coupons->deleteCoupon($request->user(), $coupon);

        return $this->success(null, __('app.shop.messages.coupon_deleted'));
    }

    public function settings(): JsonResponse
    {
        return $this->success(['settings' => $this->web->shopSettings()]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        // Reuse the web controller's validated, audit-logged update; it
        // returns the JSON envelope for API requests.
        return $this->web->updateSettings($request);
    }

    public function adjustInventory(Request $request, ShopProductVariant $variant): JsonResponse
    {
        $data = $request->validate([
            'stock_quantity' => ['nullable', 'integer', 'min:0'],
            'delta' => ['nullable', 'integer'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $variant = $this->catalog->adjustInventory($request->user(), null, $variant, $data['stock_quantity'] ?? null, $data['delta'] ?? null, $data['reason'] ?? null);

        return $this->success(['variant' => ShopPresenter::variant($variant, manage: true)]);
    }

    private function order(string $uuid): ShopOrder
    {
        return ShopOrder::query()->with(['items', 'subOrders.vendor', 'subOrders.items', 'events', 'returns', 'customer', 'invoice'])
            ->where('uuid', $uuid)
            ->firstOr(fn () => throw new ShopException('shop_order_not_found', __('app.shop.errors.order_not_found'), 404));
    }
}
