<?php

namespace App\Http\Controllers\Web\Shop;

use App\Http\Controllers\Concerns\ShopResponses;
use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Settings\Models\Setting;
use App\Modules\Settings\Services\SettingsService;
use App\Modules\Shop\Exceptions\ShopException;
use App\Modules\Shop\Models\Coupon;
use App\Modules\Shop\Models\ShopCategory;
use App\Modules\Shop\Models\ShopInventoryLog;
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
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Admin AstroShop: reports, vendors, moderation, orders, returns, coupons, settings. */
class AdminShopController extends Controller
{
    use ShopResponses;

    public function __construct(
        private readonly ShopVendorService $vendors,
        private readonly ShopCatalogService $catalog,
        private readonly ShopOrderService $orders,
        private readonly ShopCouponService $coupons,
        private readonly SettingsService $settings,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Shop/Admin/Index', [
            'reports' => self::reports(),
            'categories' => ShopCategory::query()->withCount('products')->orderBy('sort_order')->get()
                ->map(fn ($c) => ShopPresenter::category($c, admin: true))->all(),
            'coupons' => Coupon::query()->latest('id')->get()->map(fn ($c) => ShopPresenter::coupon($c))->all(),
            'settings' => $this->shopSettings(),
            'inventory' => $this->inventoryRows(),
        ]);
    }

    public static function reports(): array
    {
        $paid = ShopOrder::query()->whereIn('payment_status', ['paid', 'cod_collected', 'partially_refunded', 'refunded']);

        return [
            'orders_total' => ShopOrder::count(),
            'orders_pending_payment' => ShopOrder::where('status', 'pending_payment')->count(),
            'orders_by_status' => ShopOrder::query()->select('status', DB::raw('count(*) as c'))->groupBy('status')->pluck('c', 'status')->all(),
            'gross_paisa' => (int) (clone $paid)->sum('total_paisa'),
            'refunded_paisa' => (int) ShopOrder::sum('refunded_paisa'),
            'commission_paisa' => (int) ShopSubOrder::query()
                ->whereHas('order', fn ($q) => $q->whereIn('payment_status', ['paid', 'cod_collected', 'partially_refunded', 'refunded']))
                ->sum('commission_paisa'),
            'vendors_approved' => ShopVendor::where('status', 'approved')->count(),
            'vendors_pending' => ShopVendor::whereIn('status', ['submitted', 'under_review'])->count(),
            'products_published' => ShopProduct::where('status', 'published')->count(),
            'products_pending' => ShopProduct::where('status', 'pending')->count(),
            'returns_requested' => ShopReturn::where('status', 'requested')->count(),
            'low_stock_variants' => ShopProductVariant::query()->where('is_active', true)
                ->whereRaw('stock_quantity - reserved_quantity <= low_stock_threshold')->count(),
        ];
    }

    public function vendors(Request $request): Response
    {
        $vendors = ShopVendor::query()->with(['documents', 'user'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('id')->paginate(20)->withQueryString();

        return Inertia::render('Shop/Admin/Vendors', [
            'vendors' => collect($vendors->items())->map(fn ($v) => ShopPresenter::vendor($v, admin: true))->all(),
            'pagination' => ['current_page' => $vendors->currentPage(), 'last_page' => $vendors->lastPage(), 'total' => $vendors->total()],
            'filters' => ['status' => $request->query('status')],
        ]);
    }

    public function reviewVendor(Request $request, ShopVendor $vendor)
    {
        $data = $request->validate([
            'action' => ['required', 'in:start_review,approve,needs_correction,reject,suspend,reactivate'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);
        try {
            $vendor = $this->vendors->review($request->user(), $vendor, $data['action'], $data['reason'] ?? null);
        } catch (\Throwable $e) {
            return $this->shopFail($request, $e);
        }

        return $this->shopOk($request, ['vendor' => ShopPresenter::vendor($vendor, admin: true)],
            '/admin/shop/vendors', __('app.shop.messages.vendor_reviewed'));
    }

    public function vendorCommission(Request $request, ShopVendor $vendor)
    {
        $data = $request->validate(['commission_percent_bps' => ['nullable', 'integer', 'min:0', 'max:10000']]);
        $vendor = $this->vendors->setCommissionOverride($request->user(), $vendor, $data['commission_percent_bps'] ?? null);

        return $this->shopOk($request, ['vendor' => ShopPresenter::vendor($vendor, admin: true)],
            '/admin/shop/vendors', __('app.shop.messages.settings_saved'));
    }

    public function products(Request $request): Response
    {
        $products = ShopProduct::query()->with(['category', 'vendor', 'images', 'variants'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('id')->paginate(20)->withQueryString();

        return Inertia::render('Shop/Admin/Products', [
            'products' => collect($products->items())->map(fn ($p) => ShopPresenter::product($p, manage: true))->all(),
            'pagination' => ['current_page' => $products->currentPage(), 'last_page' => $products->lastPage(), 'total' => $products->total()],
            'filters' => ['status' => $request->query('status')],
        ]);
    }

    public function moderateProduct(Request $request, ShopProduct $product)
    {
        $data = $request->validate([
            'action' => ['required', 'in:approve,reject,archive'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);
        try {
            $product = $this->catalog->moderateProduct($request->user(), $product, $data['action'], $data['reason'] ?? null);
        } catch (\Throwable $e) {
            return $this->shopFail($request, $e);
        }

        return $this->shopOk($request, ['product' => ShopPresenter::product($product, manage: true)],
            '/admin/shop/products', __('app.shop.messages.product_moderated'));
    }

    public function storeCategory(Request $request)
    {
        $data = $request->validate(ShopValidation::category());
        $category = $this->catalog->saveCategory($request->user(), $data);

        return $this->shopOk($request, ['category' => ShopPresenter::category($category, admin: true)],
            '/admin/shop', __('app.shop.messages.category_saved'), 201);
    }

    public function updateCategory(Request $request, ShopCategory $category)
    {
        $data = $request->validate(ShopValidation::category());
        $category = $this->catalog->saveCategory($request->user(), $data, $category);

        return $this->shopOk($request, ['category' => ShopPresenter::category($category, admin: true)],
            '/admin/shop', __('app.shop.messages.category_saved'));
    }

    public function destroyCategory(Request $request, ShopCategory $category)
    {
        try {
            $this->catalog->deleteCategory($request->user(), $category);
        } catch (\Throwable $e) {
            return $this->shopFail($request, $e);
        }

        return $this->shopOk($request, null, '/admin/shop', __('app.shop.messages.category_deleted'));
    }

    public function orders(Request $request): Response
    {
        $orders = ShopOrder::query()->with(['items', 'subOrders.vendor', 'subOrders.items', 'events', 'returns', 'customer', 'invoice'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('search'), fn ($q, $s) => $q->where('reference', 'like', '%'.$s.'%')->orWhere('phone', 'like', '%'.$s.'%'))
            ->latest('id')->paginate(20)->withQueryString();

        return Inertia::render('Shop/Admin/Orders', [
            'orders' => collect($orders->items())->map(fn ($o) => ShopPresenter::order($o, admin: true))->all(),
            'returns' => ShopReturn::query()->with('order')->whereIn('status', ['requested', 'approved'])
                ->latest('id')->get()->map(fn ($r) => ShopPresenter::returnRequest($r) + ['order_reference' => $r->order?->reference])->all(),
            'pagination' => ['current_page' => $orders->currentPage(), 'last_page' => $orders->lastPage(), 'total' => $orders->total()],
            'filters' => ['status' => $request->query('status'), 'search' => $request->query('search')],
        ]);
    }

    public function transitionSubOrder(Request $request, string $uuid)
    {
        $data = $request->validate([
            'action' => ['required', 'in:processing,shipped,delivered,cancel'],
            'carrier' => ['nullable', 'string', 'max:120'],
            'tracking_number' => ['nullable', 'string', 'max:120'],
            'tracking_url' => ['nullable', 'url', 'max:1000'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);
        try {
            $subOrder = ShopSubOrder::query()->with(['items', 'vendor', 'order'])->where('uuid', $uuid)
                ->firstOr(fn () => throw new ShopException('shop_order_not_found', __('app.shop.errors.order_not_found'), 404));
            $subOrder = $data['action'] === 'cancel'
                ? $this->orders->cancelSubOrder($subOrder, $request->user(), $data['reason'] ?? null)
                : $this->orders->transitionSubOrder($subOrder, $request->user(), $data['action'], $data);
        } catch (\Throwable $e) {
            return $this->shopFail($request, $e);
        }

        return $this->shopOk($request, ['sub_order' => ShopPresenter::subOrder($subOrder, manage: true)],
            '/admin/shop/orders', __('app.shop.messages.sub_order_updated'));
    }

    public function cancelOrder(Request $request, string $uuid)
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        try {
            $order = $this->orders->cancelByAdmin($this->order($uuid), $request->user(), $data['reason'] ?? null);
        } catch (\Throwable $e) {
            return $this->shopFail($request, $e);
        }

        return $this->shopOk($request, ['order' => ShopPresenter::order($order, admin: true)],
            '/admin/shop/orders', __('app.shop.messages.order_cancelled'));
    }

    public function refundOrder(Request $request, string $uuid)
    {
        $data = $request->validate(ShopValidation::refund());
        try {
            $refund = $this->orders->adminRefund($this->order($uuid), $request->user(), $data);
        } catch (\Throwable $e) {
            return $this->shopFail($request, $e);
        }

        return $this->shopOk($request, ['refund' => [
            'id' => $refund->id, 'uuid' => $refund->uuid, 'amount_paisa' => $refund->amount_paisa,
            'breakdown' => $refund->breakdown,
        ]], '/admin/shop/orders', __('app.shop.messages.refund_issued'));
    }

    public function collectCod(Request $request, string $uuid)
    {
        try {
            $order = $this->orders->markCodCollected($this->order($uuid), $request->user());
        } catch (\Throwable $e) {
            return $this->shopFail($request, $e);
        }

        return $this->shopOk($request, ['order' => ShopPresenter::order($order, admin: true)],
            '/admin/shop/orders', __('app.shop.messages.cod_collected'));
    }

    public function reviewReturn(Request $request, ShopReturn $return)
    {
        $data = $request->validate([
            'action' => ['required', 'in:approve,reject,received'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        try {
            $return = $this->orders->reviewReturn($return, $request->user(), $data['action'], $data['note'] ?? null);
        } catch (\Throwable $e) {
            return $this->shopFail($request, $e);
        }

        return $this->shopOk($request, ['return' => ShopPresenter::returnRequest($return)],
            '/admin/shop/orders', __('app.shop.messages.return_reviewed'));
    }

    public function storeCoupon(Request $request)
    {
        $data = $request->validate(ShopValidation::coupon());
        $coupon = $this->coupons->saveCoupon($request->user(), $data);

        return $this->shopOk($request, ['coupon' => ShopPresenter::coupon($coupon)],
            '/admin/shop', __('app.shop.messages.coupon_saved'), 201);
    }

    public function updateCoupon(Request $request, Coupon $coupon)
    {
        $data = $request->validate(ShopValidation::coupon($coupon->id));
        $coupon = $this->coupons->saveCoupon($request->user(), $data, $coupon);

        return $this->shopOk($request, ['coupon' => ShopPresenter::coupon($coupon)],
            '/admin/shop', __('app.shop.messages.coupon_saved'));
    }

    public function destroyCoupon(Request $request, Coupon $coupon)
    {
        $this->coupons->deleteCoupon($request->user(), $coupon);

        return $this->shopOk($request, null, '/admin/shop', __('app.shop.messages.coupon_deleted'));
    }

    /** Commission / shipping / COD settings (also in Configuration Center). */
    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'cod_enabled' => ['nullable', 'boolean'],
            'commission_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'shipping_flat_paisa' => ['nullable', 'integer', 'min:0'],
            'shipping_free_above_paisa' => ['nullable', 'integer', 'min:0'],
            'shipping_zone_rates' => ['nullable', 'array'],
            'shipping_zone_rates.*' => ['integer', 'min:0'],
            'reservation_minutes' => ['nullable', 'integer', 'min:1', 'max:10080'],
            'return_window_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'earning_settlement_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'terms_version' => ['nullable', 'string', 'max:20'],
            'terms_text' => ['nullable', 'string', 'max:20000'],
        ]);
        foreach ($data as $key => $value) {
            if ($value === null) {
                continue;
            }
            $setting = Setting::query()->where('key', 'shop.'.$key)->first();
            if ($setting) {
                $setting->update(['value' => Setting::encodeValue($value)]);
            }
        }
        $this->settings->forgetCache();
        $this->audit->log('shop.settings_updated', null, ['keys' => array_keys($data)], actor: $request->user());

        return $this->shopOk($request, ['settings' => $this->shopSettings()],
            '/admin/shop', __('app.shop.messages.settings_saved'));
    }

    public function adjustInventory(Request $request, ShopProductVariant $variant)
    {
        $data = $request->validate([
            'stock_quantity' => ['nullable', 'integer', 'min:0'],
            'delta' => ['nullable', 'integer'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        try {
            $variant = $this->catalog->adjustInventory($request->user(), null, $variant, $data['stock_quantity'] ?? null, $data['delta'] ?? null, $data['reason'] ?? null);
        } catch (\Throwable $e) {
            return $this->shopFail($request, $e);
        }

        return $this->shopOk($request, ['variant' => ShopPresenter::variant($variant, manage: true)],
            '/admin/shop', __('app.shop.messages.inventory_updated'));
    }

    public function shopSettings(): array
    {
        return [
            'enabled' => (bool) $this->settings->get('shop.enabled', true),
            'cod_enabled' => (bool) $this->settings->get('shop.cod_enabled', true),
            'commission_percent' => (float) $this->settings->get('shop.commission_percent', 10),
            'shipping_flat_paisa' => (int) $this->settings->get('shop.shipping_flat_paisa', 15000),
            'shipping_free_above_paisa' => (int) $this->settings->get('shop.shipping_free_above_paisa', 0),
            'shipping_zone_rates' => $this->settings->get('shop.shipping_zone_rates', []),
            'reservation_minutes' => (int) $this->settings->get('shop.reservation_minutes', 60),
            'return_window_days' => (int) $this->settings->get('shop.return_window_days', 7),
            'earning_settlement_days' => (int) $this->settings->get('shop.earning_settlement_days', 7),
            'terms_version' => (string) $this->settings->get('shop.terms_version', '1.0'),
            'terms_text' => (string) $this->settings->get('shop.terms_text', ''),
        ];
    }

    /** Inventory reconciliation: cached counters vs reservation/log truth. */
    private function inventoryRows(): array
    {
        return ShopProductVariant::query()->with('product.vendor')->where('is_active', true)
            ->orderByRaw('stock_quantity - reserved_quantity asc')->limit(100)->get()
            ->map(function ($v) {
                $activeReserved = (int) DB::table('shop_stock_reservations')
                    ->where('variant_id', $v->id)->where('status', 'active')->sum('quantity');
                $logStock = (int) ShopInventoryLog::query()->where('variant_id', $v->id)->sum('stock_delta');

                return [
                    'variant_id' => $v->id, 'sku' => $v->sku,
                    'product_name' => $v->product?->name_en,
                    'vendor_name' => $v->product?->vendor?->shop_name,
                    'stock_quantity' => $v->stock_quantity,
                    'reserved_quantity' => $v->reserved_quantity,
                    'available_quantity' => $v->availableQuantity(),
                    'active_reservations' => $activeReserved,
                    'reserved_matches' => $activeReserved === $v->reserved_quantity,
                    'log_stock_delta' => $logStock,
                    'is_low_stock' => $v->availableQuantity() <= $v->low_stock_threshold,
                ];
            })->all();
    }

    private function order(string $uuid): ShopOrder
    {
        return ShopOrder::query()->with(['items', 'subOrders.vendor', 'subOrders.items', 'events', 'returns', 'customer', 'invoice'])
            ->where('uuid', $uuid)
            ->firstOr(fn () => throw new ShopException('shop_order_not_found', __('app.shop.errors.order_not_found'), 404));
    }
}
