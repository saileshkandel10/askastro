<?php

namespace App\Http\Controllers\Web\Shop;

use App\Http\Controllers\Concerns\ShopResponses;
use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Finance\Models\AstrologerEarning;
use App\Modules\Finance\Models\AstrologerPayoutMethod;
use App\Modules\Finance\Models\WithdrawalRequest;
use App\Modules\Finance\Services\WithdrawalService;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Settings\Services\SettingsService;
use App\Modules\Shop\Exceptions\ShopException;
use App\Modules\Shop\Models\ShopCategory;
use App\Modules\Shop\Models\ShopProduct;
use App\Modules\Shop\Models\ShopProductImage;
use App\Modules\Shop\Models\ShopProductVariant;
use App\Modules\Shop\Models\ShopProvince;
use App\Modules\Shop\Models\ShopSubOrder;
use App\Modules\Shop\Models\ShopVendorDocument;
use App\Modules\Shop\Services\ShopCatalogService;
use App\Modules\Shop\Services\ShopOrderService;
use App\Modules\Shop\Services\ShopPresenter;
use App\Modules\Shop\Services\ShopValidation;
use App\Modules\Shop\Services\ShopVendorService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/** Vendor application + dashboard (products, orders, earnings, inventory). */
class ShopVendorController extends Controller
{
    use ShopResponses;

    public function __construct(
        private readonly ShopVendorService $vendors,
        private readonly ShopCatalogService $catalog,
        private readonly ShopOrderService $orders,
        private readonly WalletService $wallets,
        private readonly SettingsService $settings,
        private readonly AuditLogger $audit,
        private readonly WithdrawalService $withdrawals,
    ) {}

    public function apply(Request $request): Response
    {
        $vendor = $this->vendors->forUser($request->user())->load('documents');

        return Inertia::render('Shop/Vendor/Apply', [
            'vendor' => ShopPresenter::vendor($vendor),
            'provinces' => ShopProvince::query()->where('is_active', true)->orderBy('sort_order')->get()
                ->map(fn ($p) => ShopPresenter::province($p))->all(),
            'terms_version' => (string) $this->settings->get('shop.terms_version', '1.0'),
            'terms_text' => (string) $this->settings->get('shop.terms_text', ''),
        ]);
    }

    public function updateApplication(Request $request)
    {
        $data = $request->validate(ShopValidation::vendorApplication());
        try {
            $vendor = $this->vendors->updateApplication($request->user(), $data);
        } catch (\Throwable $e) {
            return $this->shopFail($request, $e);
        }

        return $this->shopOk($request, ['vendor' => ShopPresenter::vendor($vendor)],
            '/shop/vendor/apply', __('app.shop.messages.application_saved'));
    }

    public function submitApplication(Request $request)
    {
        try {
            $vendor = $this->vendors->submit($request->user());
        } catch (\Throwable $e) {
            return $this->shopFail($request, $e);
        }

        return $this->shopOk($request, ['vendor' => ShopPresenter::vendor($vendor)],
            '/shop/vendor/apply', __('app.shop.messages.application_submitted'));
    }

    public function storeDocument(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', 'in:identity,pan,business_registration,other'],
            'document' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
        ]);
        try {
            $document = $this->vendors->storeDocument($request->user(), $request->file('document'), $data['type']);
        } catch (\Throwable $e) {
            return $this->shopFail($request, $e);
        }

        return $this->shopOk($request, ['document' => ['id' => $document->id, 'type' => $document->type, 'original_name' => $document->original_name]],
            '/shop/vendor/apply', __('app.shop.messages.document_uploaded'), 201);
    }

    public function destroyDocument(Request $request, ShopVendorDocument $document)
    {
        try {
            $this->vendors->deleteDocument($request->user(), $document);
        } catch (\Throwable $e) {
            return $this->shopFail($request, $e);
        }

        return $this->shopOk($request, null, '/shop/vendor/apply', __('app.shop.messages.document_deleted'));
    }

    /** Private KYC download: owner or shop.vendors.view staff (audit-logged). */
    public function downloadDocument(Request $request, ShopVendorDocument $document)
    {
        $document->loadMissing('vendor');
        $user = $request->user();
        $isOwner = $document->vendor?->user_id === $user->id;
        if (! $isOwner && ! $user->hasPermission('shop.vendors.view')) {
            abort(403);
        }
        if (! $isOwner) {
            $this->audit->log('shop.kyc_document_viewed', $document->vendor, ['document_id' => $document->id], actor: $user);
        }
        abort_unless(Storage::disk($document->disk)->exists($document->path), 404);

        return Storage::disk($document->disk)->download($document->path, $document->original_name ?: 'document');
    }

    public function dashboard(Request $request): Response
    {
        $vendor = $this->vendors->approvedFor($request->user());
        $products = $vendor->products()->with(['category', 'vendor', 'images', 'variants'])->latest('id')->get();
        $subOrders = $vendor->subOrders()->with(['items', 'vendor', 'order'])->latest('id')->limit(50)->get();
        $wallet = $this->wallets->earningsWallet($request->user());
        $earnings = AstrologerEarning::query()->where('wallet_id', $wallet->id)
            ->where('service', 'astroshop')->latest('id')->limit(50)->get();

        return Inertia::render('Shop/Vendor/Dashboard', [
            'vendor' => ShopPresenter::vendor($vendor),
            'products' => $products->map(fn ($p) => ShopPresenter::product($p, manage: true))->all(),
            'categories' => ShopCategory::query()->where('is_active', true)->orderBy('sort_order')->get()
                ->map(fn ($c) => ShopPresenter::category($c))->all(),
            'sub_orders' => $subOrders->map(fn ($s) => ShopPresenter::subOrder($s, manage: true) + [
                'order_reference' => $s->order?->reference,
                'order_uuid' => $s->order?->uuid,
                'payment_status' => $s->order?->payment_status,
                'payment_method' => $s->order?->payment_method,
                'recipient_name' => $s->order?->recipient_name,
                'phone' => $s->order?->phone,
                'address' => $s->order ? trim(($s->order->street ? $s->order->street.', ' : '').'Ward '.$s->order->ward.', '.$s->order->municipality.', '.$s->order->district.', '.$s->order->province) : null,
            ])->all(),
            'wallet' => [
                'pending_paisa' => $wallet->pending_paisa,
                'available_paisa' => $wallet->available_paisa,
                'reserved_paisa' => $wallet->reserved_paisa,
            ],
            'earnings' => $earnings->map(fn ($e) => [
                'id' => $e->id, 'gross_paisa' => $e->gross_paisa, 'commission_paisa' => $e->commission_paisa,
                'net_paisa' => $e->net_paisa, 'status' => $e->status,
                'available_at' => $e->available_at?->toIso8601String(),
                'reference' => $e->metadata['shop_order_reference'] ?? null,
                'created_at' => $e->created_at?->toIso8601String(),
            ])->all(),
            'payout_methods' => AstrologerPayoutMethod::query()->where('user_id', $request->user()->id)->where('is_active', true)->get()
                ->map(fn ($m) => ['id' => $m->id, 'type' => $m->type, 'account_name' => $m->account_name, 'masked_account' => $m->maskedAccount(), 'is_default' => $m->is_default])->all(),
            'withdrawals' => WithdrawalRequest::query()->where('user_id', $request->user()->id)->latest('id')->limit(20)->get()
                ->map(fn ($w) => ['uuid' => $w->uuid, 'amount_paisa' => $w->amount_paisa, 'status' => $w->status, 'created_at' => $w->created_at?->toIso8601String()])->all(),
            'min_withdrawal_paisa' => (int) $this->settings->get('finance.min_withdrawal_paisa', 50000),
            'stats' => [
                'products' => $products->count(),
                'published' => $products->where('status', 'published')->count(),
                'pending_orders' => $subOrders->whereIn('status', ['confirmed', 'processing'])->count(),
                'low_stock' => $products->flatMap->variants->filter(fn ($v) => $v->is_active && $v->availableQuantity() <= $v->low_stock_threshold)->count(),
            ],
        ]);
    }

    // ---- Products -------------------------------------------------------------

    public function storeProduct(Request $request)
    {
        $data = $request->validate(ShopValidation::product());
        try {
            $vendor = $this->vendors->approvedFor($request->user());
            $this->assertSkus($data['variants']);
            $product = $this->catalog->createProduct($vendor, $data);
        } catch (\Throwable $e) {
            return $this->shopFail($request, $e);
        }

        return $this->shopOk($request, ['product' => ShopPresenter::product($product, manage: true)],
            '/shop/vendor', __('app.shop.messages.product_saved'), 201);
    }

    public function updateProduct(Request $request, ShopProduct $product)
    {
        $data = $request->validate(ShopValidation::product($product->id));
        try {
            $vendor = $this->vendors->approvedFor($request->user());
            $this->assertSkus($data['variants'], $product->id);
            $product = $this->catalog->updateProduct($vendor, $product, $data);
        } catch (\Throwable $e) {
            return $this->shopFail($request, $e);
        }

        return $this->shopOk($request, ['product' => ShopPresenter::product($product, manage: true)],
            '/shop/vendor', __('app.shop.messages.product_saved'));
    }

    public function transitionProduct(Request $request, ShopProduct $product)
    {
        $data = $request->validate(['action' => ['required', 'in:submit,publish,archive,unarchive']]);
        try {
            $vendor = $this->vendors->approvedFor($request->user());
            $product = $this->catalog->transitionProduct($vendor, $product, $data['action']);
        } catch (\Throwable $e) {
            return $this->shopFail($request, $e);
        }

        return $this->shopOk($request, ['product' => ShopPresenter::product($product, manage: true)],
            '/shop/vendor', __('app.shop.messages.product_'.$data['action']));
    }

    public function storeImage(Request $request, ShopProduct $product)
    {
        $data = $request->validate(ShopValidation::image());
        try {
            $vendor = $this->vendors->approvedFor($request->user());
            $image = $this->catalog->storeImage($vendor, $product, $request->file('image'), $data['alt'] ?? null);
        } catch (\Throwable $e) {
            return $this->shopFail($request, $e);
        }

        return $this->shopOk($request, ['image' => ['id' => $image->id, 'url' => $image->url()]],
            '/shop/vendor', __('app.shop.messages.image_uploaded'), 201);
    }

    public function destroyImage(Request $request, ShopProduct $product, ShopProductImage $image)
    {
        try {
            $vendor = $this->vendors->approvedFor($request->user());
            $this->catalog->deleteImage($vendor, $product, $image);
        } catch (\Throwable $e) {
            return $this->shopFail($request, $e);
        }

        return $this->shopOk($request, null, '/shop/vendor', __('app.shop.messages.image_deleted'));
    }

    public function adjustInventory(Request $request, ShopProductVariant $variant)
    {
        $data = $request->validate([
            'stock_quantity' => ['nullable', 'integer', 'min:0'],
            'delta' => ['nullable', 'integer'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        try {
            $vendor = $this->vendors->approvedFor($request->user());
            $variant = $this->catalog->adjustInventory($request->user(), $vendor, $variant, $data['stock_quantity'] ?? null, $data['delta'] ?? null, $data['reason'] ?? null);
        } catch (\Throwable $e) {
            return $this->shopFail($request, $e);
        }

        return $this->shopOk($request, ['variant' => ShopPresenter::variant($variant, manage: true)],
            '/shop/vendor', __('app.shop.messages.inventory_updated'));
    }

    // ---- Sub-orders ---------------------------------------------------------------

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
            $vendor = $this->vendors->approvedFor($request->user());
            $subOrder = $this->ownSubOrder($vendor->id, $uuid);
            $subOrder = $data['action'] === 'cancel'
                ? $this->orders->cancelSubOrder($subOrder, $request->user(), $data['reason'] ?? null)
                : $this->orders->transitionSubOrder($subOrder, $request->user(), $data['action'], $data);
        } catch (\Throwable $e) {
            return $this->shopFail($request, $e);
        }

        return $this->shopOk($request, ['sub_order' => ShopPresenter::subOrder($subOrder, manage: true)],
            '/shop/vendor', __('app.shop.messages.sub_order_updated'));
    }

    public function collectCod(Request $request, string $uuid)
    {
        try {
            $vendor = $this->vendors->approvedFor($request->user());
            $subOrder = $this->ownSubOrder($vendor->id, $uuid);
            $order = $this->orders->markCodCollected($subOrder->order, $request->user());
        } catch (\Throwable $e) {
            return $this->shopFail($request, $e);
        }

        return $this->shopOk($request, ['order' => ShopPresenter::order($order)],
            '/shop/vendor', __('app.shop.messages.cod_collected'));
    }

    /** Vendor payout method + withdrawal reuse the Finance pipeline. */
    public function storePayoutMethod(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', 'in:bank,esewa,khalti,fonepay'],
            'account_name' => ['required', 'string', 'max:128'],
            'account_number' => ['required', 'string', 'max:64'],
            'bank_name' => ['nullable', 'string', 'max:128'],
            'branch' => ['nullable', 'string', 'max:128'],
            'is_default' => ['nullable', 'boolean'],
        ]);
        try {
            $this->vendors->approvedFor($request->user());
            if (! empty($data['is_default'])) {
                AstrologerPayoutMethod::query()->where('user_id', $request->user()->id)->update(['is_default' => false]);
            }
            $method = AstrologerPayoutMethod::create(array_merge($data, ['user_id' => $request->user()->id, 'is_active' => true]));
        } catch (\Throwable $e) {
            return $this->shopFail($request, $e);
        }

        return $this->shopOk($request, ['payout_method' => ['id' => $method->id, 'type' => $method->type, 'masked_account' => $method->maskedAccount()]],
            '/shop/vendor', __('app.shop.messages.settings_saved'), 201);
    }

    public function withdraw(Request $request)
    {
        $data = $request->validate([
            'amount_paisa' => ['required', 'integer', 'min:1'],
            'payout_method_id' => ['nullable', 'integer'],
            'idempotency_key' => ['required', 'string', 'max:128'],
        ]);
        try {
            $this->vendors->approvedFor($request->user());
            $withdrawal = $this->withdrawals->request($request->user(), $data['amount_paisa'], $data['payout_method_id'] ?? null, $data['idempotency_key']);
        } catch (\App\Modules\Finance\Exceptions\InsufficientFundsException $e) {
            return $this->shopFail($request, $e);
        } catch (\InvalidArgumentException $e) {
            return $this->shopFail($request, new ShopException('shop_withdrawal_invalid', $e->getMessage()));
        } catch (\Throwable $e) {
            return $this->shopFail($request, $e);
        }

        return $this->shopOk($request, ['withdrawal' => ['uuid' => $withdrawal->uuid, 'amount_paisa' => $withdrawal->amount_paisa, 'status' => $withdrawal->status]],
            '/shop/vendor', __('app.shop.messages.settings_saved'), 201);
    }

    private function ownSubOrder(int $vendorId, string $uuid): ShopSubOrder
    {
        return ShopSubOrder::query()->with(['items', 'vendor', 'order'])
            ->where('uuid', $uuid)->where('vendor_id', $vendorId)
            ->firstOr(fn () => throw new ShopException('shop_order_not_found', __('app.shop.errors.order_not_found'), 404));
    }

    private function assertSkus(array $variants, ?int $ignoreProductId = null): void
    {
        $conflicts = ShopValidation::skuConflicts($variants, $ignoreProductId);
        if ($conflicts !== []) {
            throw new ShopException('shop_sku_taken', __('app.shop.errors.sku_taken').' '.implode(', ', $conflicts));
        }
    }
}
