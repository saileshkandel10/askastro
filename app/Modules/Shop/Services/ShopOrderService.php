<?php

namespace App\Modules\Shop\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Finance\Exceptions\InsufficientFundsException;
use App\Modules\Finance\Exceptions\ProviderNotConfiguredException;
use App\Modules\Finance\Models\AstrologerEarning;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\JournalEntry;
use App\Modules\Finance\Services\CommissionService;
use App\Modules\Finance\Services\LedgerService;
use App\Modules\Finance\Services\PaymentService;
use App\Modules\Finance\Services\ProviderManager;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Finance\Support\Money;
use App\Modules\Settings\Services\SettingsService;
use App\Modules\Shop\Exceptions\ShopException;
use App\Modules\Shop\Models\ShopCart;
use App\Modules\Shop\Models\ShopInventoryLog;
use App\Modules\Shop\Models\ShopOrder;
use App\Modules\Shop\Models\ShopOrderEvent;
use App\Modules\Shop\Models\ShopOrderItem;
use App\Modules\Shop\Models\ShopOrderRefund;
use App\Modules\Shop\Models\ShopProductVariant;
use App\Modules\Shop\Models\ShopProvince;
use App\Modules\Shop\Models\ShopReturn;
use App\Modules\Shop\Models\ShopStockReservation;
use App\Modules\Shop\Models\ShopSubOrder;
use App\Modules\Shop\Models\ShopVendor;
use App\Modules\Shop\Notifications\ShopNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * AstroShop orders: checkout with transactional stock reservation,
 * wallet / gateway / COD payment, per-vendor sub-orders for
 * fulfillment, cancellations, returns and ledger refunds with vendor
 * earnings clawback. Money moves only through the Phase 3 ledger:
 *
 *   capture:  Dr customer available/promo (or Dr clearing for COD)
 *             Cr vendor pending earnings (net + shipping share)
 *             Cr platform commission (4000)
 *   refund:   per vendor via WalletService::refundConsultation
 *             (pending -> available clawback, commission reversal,
 *             shortfall to receivable account 1300).
 *
 * Vendor earnings are AstrologerEarning rows (service=astroshop,
 * reference = sub-order) so settlement/withdrawal reuse Finance.
 * The client never supplies prices, totals or stock.
 */
class ShopOrderService
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly LedgerService $ledger,
        private readonly CommissionService $commission,
        private readonly PaymentService $payments,
        private readonly ProviderManager $providers,
        private readonly ShopCartService $carts,
        private readonly ShopCouponService $coupons,
        private readonly ShopPricingService $pricing,
        private readonly SettingsService $settings,
        private readonly AuditLogger $audit,
    ) {}

    // ---- Checkout -----------------------------------------------------------

    /**
     * Place an order from the customer's cart (or explicit items for
     * API/buy-now). Wallet payment captures atomically inside the
     * checkout transaction — insufficient balance rolls everything
     * back, cart intact. Gateway orders stay pending_payment with a
     * stock reservation that expires; COD confirms immediately.
     *
     * @return array{order: ShopOrder, initiation: ?array}
     */
    public function placeOrder(User $customer, array $data, ?ShopCart $cart = null): array
    {
        if (! $this->pricing->enabled()) {
            throw new ShopException('shop_disabled', __('app.shop.errors.disabled'), 503);
        }
        $method = $data['payment_method'];
        if ($method === 'cod' && ! $this->pricing->codEnabled()) {
            throw new ShopException('shop_cod_disabled', __('app.shop.errors.cod_disabled'));
        }
        if ($method === 'gateway') {
            $provider = $this->providers->provider($data['provider'] ?? '');
            if (! $provider->configured()) {
                throw new ProviderNotConfiguredException($data['provider'] ?? '');
            }
        }

        $idempotencyKey = $data['idempotency_key'] ?? null;
        if ($idempotencyKey) {
            $existing = ShopOrder::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                if ($existing->customer_id !== $customer->id) {
                    throw new ShopException('shop_idempotency_conflict', __('app.shop.errors.idempotency_conflict'), 409);
                }

                return ['order' => $this->loadOrder($existing), 'initiation' => null];
            }
        }

        $province = ShopProvince::query()->where('slug', $data['province'])->where('is_active', true)->first();
        if (! $province) {
            throw new ShopException('shop_province_invalid', __('app.shop.errors.province_invalid'));
        }

        $requested = $this->requestedItems($data, $cart);
        if ($requested === []) {
            throw new ShopException('shop_cart_empty', __('app.shop.errors.cart_empty'));
        }

        $order = DB::transaction(function () use ($customer, $data, $cart, $province, $requested, $method, $idempotencyKey) {
            // Lock variants in id order: concurrent checkouts serialize
            // here, so the last unit can only be reserved once.
            $variants = ShopProductVariant::query()->with('product.vendor', 'product.category')
                ->whereIn('id', array_keys($requested))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $lines = [];
            $subtotal = 0;
            foreach ($requested as $variantId => $quantity) {
                $variant = $variants->get($variantId);
                if (! $variant || ! $variant->is_active || ! $variant->product
                    || $variant->product->status !== 'published'
                    || $variant->product->vendor?->status !== 'approved') {
                    throw new ShopException('shop_product_not_found', __('app.shop.errors.product_not_found'), 404);
                }
                if ($quantity > $variant->availableQuantity()) {
                    throw new ShopException('shop_out_of_stock', __('app.shop.errors.out_of_stock').' '.$variant->sku);
                }
                $lineTotal = $variant->price_paisa * $quantity;
                $subtotal += $lineTotal;
                $lines[] = ['variant' => $variant, 'quantity' => $quantity, 'line_total' => $lineTotal];
            }

            $coupon = null;
            $discount = 0;
            $couponCode = $data['coupon_code'] ?? $cart?->coupon_code;
            if ($couponCode) {
                $quote = $this->coupons->quote($couponCode, $subtotal, $customer, lock: true);
                $coupon = $quote['coupon'];
                $discount = $quote['discount_paisa'];
            }
            $this->allocateDiscount($lines, $discount);
            $shipping = $this->pricing->shippingFor($province->slug, $subtotal - $discount);
            $total = $subtotal - $discount + $shipping;

            $reservationExpires = $method === 'gateway' ? now()->addMinutes($this->pricing->reservationMinutes()) : null;
            $order = ShopOrder::create([
                'uuid' => (string) Str::uuid(),
                'reference' => 'AA-SHOP-'.strtoupper(Str::random(8)),
                'customer_id' => $customer->id,
                'status' => $method === 'gateway' ? 'pending_payment' : 'confirmed',
                'payment_method' => $method,
                'payment_status' => $method === 'cod' ? 'cod_pending' : 'unpaid',
                'currency' => 'NPR',
                'subtotal_paisa' => $subtotal,
                'discount_paisa' => $discount,
                'shipping_paisa' => $shipping,
                'total_paisa' => $total,
                'coupon_id' => $coupon?->id,
                'coupon_code' => $coupon?->code,
                'recipient_name' => $data['recipient_name'],
                'phone' => $data['phone'],
                'province' => $province->slug,
                'district' => $data['district'],
                'municipality' => $data['municipality'],
                'ward' => (string) $data['ward'],
                'street' => $data['street'] ?? null,
                'delivery_note' => $data['delivery_note'] ?? null,
                'reservation_expires_at' => $reservationExpires,
                'confirmed_at' => $method === 'gateway' ? null : now(),
                'idempotency_key' => $idempotencyKey,
            ]);
            $order->update(['reference' => sprintf('AA-SHOP-%s-%06d', now()->format('Ymd'), $order->id)]);

            // Group lines per vendor into sub-orders; allocate shipping
            // proportionally to after-discount subtotal.
            $byVendor = collect($lines)->groupBy(fn ($l) => $l['variant']->product->vendor_id);
            $afterDiscount = max(1, $subtotal - $discount);
            $shippingAllocated = 0;
            $vendorIds = $byVendor->keys()->all();
            foreach ($byVendor as $vendorId => $vendorLines) {
                $vendor = $vendorLines->first()['variant']->product->vendor;
                $vendorSubtotal = $vendorLines->sum(fn ($l) => $l['line_total'] - $l['discount']);
                $isLast = $vendorId === end($vendorIds);
                $shippingShare = $isLast
                    ? $shipping - $shippingAllocated
                    : intdiv($shipping * $vendorSubtotal, $afterDiscount);
                $shippingAllocated += $shippingShare;

                $subOrder = ShopSubOrder::create([
                    'uuid' => (string) Str::uuid(),
                    'reference' => $order->reference.'-V'.$vendorId,
                    'order_id' => $order->id,
                    'vendor_id' => $vendorId,
                    'status' => $method === 'gateway' ? 'pending' : 'confirmed',
                    'subtotal_paisa' => $vendorSubtotal,
                    'shipping_share_paisa' => $shippingShare,
                ]);

                $commissionTotal = 0;
                $netTotal = 0;
                foreach ($vendorLines as $line) {
                    $variant = $line['variant'];
                    $netLine = $line['line_total'] - $line['discount'];
                    $resolved = $this->pricing->commissionFor($vendor, $variant->product->category);
                    $commission = Money::percentBps($netLine, $resolved['percent_bps']);
                    $commissionTotal += $commission;
                    $netTotal += $netLine - $commission;

                    ShopOrderItem::create([
                        'order_id' => $order->id,
                        'sub_order_id' => $subOrder->id,
                        'vendor_id' => $vendorId,
                        'product_id' => $variant->product_id,
                        'variant_id' => $variant->id,
                        'product_name_snapshot' => $variant->product->localizedName('en'),
                        'variant_name_snapshot' => $variant->localizedName('en') ?: null,
                        'sku_snapshot' => $variant->sku,
                        'unit_price_paisa' => $variant->price_paisa,
                        'quantity' => $line['quantity'],
                        'line_total_paisa' => $line['line_total'],
                        'discount_paisa' => $line['discount'],
                        'commission_percent_bps' => $resolved['percent_bps'],
                        'commission_scope' => $resolved['scope'],
                        'commission_paisa' => $commission,
                        'vendor_net_paisa' => $netLine - $commission,
                    ]);

                    // Reserve stock transactionally.
                    $variant->increment('reserved_quantity', $line['quantity']);
                    ShopStockReservation::create([
                        'order_id' => $order->id, 'variant_id' => $variant->id,
                        'quantity' => $line['quantity'], 'status' => 'active',
                        'expires_at' => $reservationExpires,
                    ]);
                    $this->logInventory($variant->fresh(), 'reservation', 0, $line['quantity'], $customer, $order->reference);
                }
                $subOrder->update([
                    'commission_paisa' => $commissionTotal,
                    'vendor_net_paisa' => $netTotal + $shippingShare,
                ]);
            }

            if ($coupon && $discount > 0) {
                $this->coupons->redeem($coupon, $customer, $order, $discount);
            }
            $this->event($order, null, $customer, null, $order->status, 'order_placed');

            if ($method === 'wallet') {
                $this->captureFromWallet($order, $customer); // throws -> full rollback
            } elseif ($total === 0 && $method !== 'cod') {
                $order->update(['status' => 'confirmed', 'payment_status' => 'paid', 'paid_at' => now(), 'confirmed_at' => now(), 'reservation_expires_at' => null]);
                $order->subOrders()->update(['status' => 'confirmed']);
                $order->reservations()->update(['expires_at' => null]);
            }

            if ($cart) {
                $this->carts->clear($cart);
            }

            return $order;
        });

        $initiation = null;
        if ($method === 'gateway' && $order->status === 'pending_payment') {
            $result = $this->initiateGateway($order, $customer, $data['provider']);
            $initiation = $result['initiation'];
            $order = $result['order'];
        }

        $this->notifyOrderPlaced($order);

        return ['order' => $this->loadOrder($order), 'initiation' => $initiation];
    }

    /** Pay a pending order from the wallet. Duplicate pay is a no-op. */
    public function payWithWallet(ShopOrder $order, User $customer): ShopOrder
    {
        if ($order->payment_status === 'paid') {
            return $this->loadOrder($order);
        }
        if ($order->status !== 'pending_payment') {
            throw new ShopException('shop_order_not_payable', __('app.shop.errors.order_not_payable'));
        }
        if ($order->reservation_expires_at && $order->reservation_expires_at->isPast()) {
            $this->expireOrder($order);
            throw new ShopException('shop_order_expired', __('app.shop.errors.order_expired'));
        }

        DB::transaction(function () use ($order, $customer) {
            $locked = ShopOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($locked->payment_status === 'paid') {
                return;
            }
            if ($locked->status !== 'pending_payment') {
                throw new ShopException('shop_order_not_payable', __('app.shop.errors.order_not_payable'));
            }
            $this->captureFromWallet($locked, $customer);
        });

        $order = $this->loadOrder($order->fresh());
        $this->notifyOrderPaid($order);

        return $order;
    }

    /** Initiate/reuse a gateway payment for a pending order. */
    public function initiateGateway(ShopOrder $order, User $customer, string $providerKey): array
    {
        if ($order->status !== 'pending_payment') {
            throw new ShopException('shop_order_not_payable', __('app.shop.errors.order_not_payable'));
        }
        $result = $this->payments->initiateForShopOrder(
            $customer, $providerKey, $order->total_paisa,
            'shop:gateway:'.$order->uuid, $order->uuid,
        );
        $order->update(['payment_id' => $result['payment']->id, 'payment_method' => 'gateway']);

        return ['order' => $this->loadOrder($order->fresh()), 'payment' => $result['payment'], 'initiation' => $result['initiation']];
    }

    /**
     * Gateway completion hook (PaymentCompleted listener): the wallet
     * was just credited the order total; settle the order from it. If
     * the order already expired/was cancelled the money simply stays
     * in the customer's wallet — never lost, never double-charged.
     */
    public function settleGatewayPayment(string $orderUuid, User $customer): void
    {
        try {
            $order = ShopOrder::query()->where('uuid', $orderUuid)->where('customer_id', $customer->id)->first();
            if (! $order || $order->status !== 'pending_payment') {
                return;
            }
            $this->payWithWallet($order, $customer);
        } catch (\Throwable $e) {
            Log::warning('AstroShop gateway settlement deferred; funds remain in wallet.', [
                'order_uuid' => $orderUuid, 'error' => $e->getMessage(),
            ]);
        }
    }

    /** COD cash collected (vendor own sub-order or admin): capture to ledger. */
    public function markCodCollected(ShopOrder $order, User $actor): ShopOrder
    {
        if ($order->payment_method !== 'cod' || $order->payment_status !== 'cod_pending') {
            throw new ShopException('shop_cod_not_collectable', __('app.shop.errors.cod_not_collectable'));
        }
        DB::transaction(function () use ($order, $actor) {
            $locked = ShopOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($locked->payment_status !== 'cod_pending') {
                return;
            }
            $this->capture($locked, [
                ['account' => '1000', 'debit' => $locked->total_paisa, 'memo' => 'COD collected '.$locked->reference],
            ], 'shop:cod:'.$locked->uuid);
            $locked->update(['payment_status' => 'cod_collected', 'paid_at' => now()]);
            $this->issueInvoice($locked);
            $this->event($locked, null, $actor, $locked->status, $locked->status, 'cod_collected');
            $this->audit->log('shop.cod_collected', $locked, actor: $actor);
        });

        return $this->loadOrder($order->fresh());
    }

    // ---- Cancellation ---------------------------------------------------------

    /** Customer cancel: pending_payment or confirmed (not yet processing). */
    public function cancelByCustomer(ShopOrder $order, User $customer, ?string $reason = null): ShopOrder
    {
        if (! in_array($order->status, ['pending_payment', 'confirmed'], true)) {
            throw new ShopException('shop_order_not_cancellable', __('app.shop.errors.order_not_cancellable'));
        }

        return $this->cancelOrder($order, $customer, $reason);
    }

    /** Admin cancel: also from processing (not shipped). Full refund if paid. */
    public function cancelByAdmin(ShopOrder $order, User $admin, ?string $reason = null): ShopOrder
    {
        if (! in_array($order->status, ['pending_payment', 'confirmed', 'processing'], true)) {
            throw new ShopException('shop_order_not_cancellable', __('app.shop.errors.order_not_cancellable'));
        }
        $order = $this->cancelOrder($order, $admin, $reason);
        $this->audit->log('shop.order_cancelled_admin', $order, ['reason' => $reason], actor: $admin);

        return $order;
    }

    private function cancelOrder(ShopOrder $order, User $actor, ?string $reason): ShopOrder
    {
        DB::transaction(function () use ($order, $actor, $reason) {
            $locked = ShopOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (in_array($locked->status, ['cancelled', 'refunded', 'delivered', 'returned', 'shipped'], true)) {
                throw new ShopException('shop_order_not_cancellable', __('app.shop.errors.order_not_cancellable'));
            }
            $wasPaid = in_array($locked->payment_status, ['paid', 'cod_collected'], true);
            $from = $locked->status;

            $this->releaseReservations($locked, $actor);
            $this->coupons->releaseForOrder($locked);
            $locked->subOrders()->whereNotIn('status', ['delivered', 'returned'])
                ->update(['status' => 'cancelled', 'cancelled_at' => now()]);
            $locked->update([
                'status' => 'cancelled', 'cancelled_at' => now(), 'cancellation_reason' => $reason,
                'reservation_expires_at' => null,
            ]);
            $this->event($locked, null, $actor, $from, 'cancelled', $reason);

            if ($wasPaid && $locked->total_paisa > $locked->refunded_paisa) {
                $this->refundRemaining($locked, $actor, 'cancel:'.$locked->uuid, $reason ?: 'order_cancelled', includeShipping: true);
            }
        });

        $order = $this->loadOrder($order->fresh());
        $this->notifyOrderCancelled($order);

        return $order;
    }

    /** Vendor cancels own sub-order before shipment; that vendor's lines refund. */
    public function cancelSubOrder(ShopSubOrder $subOrder, User $actor, ?string $reason = null): ShopSubOrder
    {
        if (! in_array($subOrder->status, ['pending', 'confirmed', 'processing'], true)) {
            throw new ShopException('shop_order_not_cancellable', __('app.shop.errors.order_not_cancellable'));
        }
        DB::transaction(function () use ($subOrder, $actor, $reason) {
            $locked = ShopSubOrder::query()->whereKey($subOrder->id)->lockForUpdate()->firstOrFail();
            // Final-audit fix: re-check state under the lock (a concurrent
            // shipment must not be cancelled/refunded after fulfillment).
            if (! in_array($locked->status, ['pending', 'confirmed', 'processing'], true)) {
                throw new ShopException('shop_order_not_cancellable', __('app.shop.errors.order_not_cancellable'));
            }
            $order = ShopOrder::query()->whereKey($locked->order_id)->lockForUpdate()->firstOrFail();
            $wasPaid = in_array($order->payment_status, ['paid', 'cod_collected'], true);

            foreach ($locked->items as $item) {
                $this->releaseReservationForItem($order, $item, $actor);
            }
            $locked->update(['status' => 'cancelled', 'cancelled_at' => now()]);
            $this->event($order, $locked, $actor, $order->status, $order->status, 'sub_order_cancelled');

            if ($wasPaid) {
                $items = $locked->items->filter(fn ($i) => $i->refunded_quantity < $i->quantity)
                    ->map(fn ($i) => ['item' => $i, 'quantity' => $i->quantity - $i->refunded_quantity])->all();
                if ($items !== []) {
                    $this->refundItems($order, $items, $actor, 'subcancel:'.$locked->uuid, $reason ?: 'vendor_cancelled', restock: false, includeShippingForSubOrders: [$locked->id]);
                }
            }
            $this->recomputeParentStatus($order->fresh(), $actor);
        });

        return $subOrder->fresh(['items', 'vendor', 'order']);
    }

    // ---- Fulfillment -----------------------------------------------------------

    /** Vendor/admin sub-order transition: processing|shipped|delivered. */
    public function transitionSubOrder(ShopSubOrder $subOrder, User $actor, string $action, array $data = []): ShopSubOrder
    {
        $allowed = [
            'processing' => ['confirmed'],
            'shipped' => ['processing', 'confirmed'],
            'delivered' => ['shipped'],
        ];
        if (! isset($allowed[$action]) || ! in_array($subOrder->status, $allowed[$action], true)) {
            throw new ShopException('shop_invalid_transition', __('app.shop.errors.invalid_transition'));
        }

        DB::transaction(function () use ($subOrder, $actor, $action, $data, $allowed) {
            $locked = ShopSubOrder::query()->whereKey($subOrder->id)->lockForUpdate()->firstOrFail();
            // Final-audit fix: re-check transition under the lock so a
            // duplicate/concurrent ship cannot fulfill stock twice.
            if (! in_array($locked->status, $allowed[$action], true)) {
                throw new ShopException('shop_invalid_transition', __('app.shop.errors.invalid_transition'));
            }
            $order = ShopOrder::query()->whereKey($locked->order_id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if ($action === 'shipped') {
                // Fulfillment: stock and reserved both decrement.
                foreach ($locked->items as $item) {
                    $this->fulfillReservationForItem($order, $item, $actor);
                }
                $locked->update([
                    'status' => 'shipped', 'shipped_at' => now(),
                    'carrier' => $data['carrier'] ?? $locked->carrier,
                    'tracking_number' => $data['tracking_number'] ?? $locked->tracking_number,
                    'tracking_url' => $data['tracking_url'] ?? $locked->tracking_url,
                ]);
            } elseif ($action === 'delivered') {
                $locked->update(['status' => 'delivered', 'delivered_at' => now()]);
            } else {
                $locked->update(['status' => 'processing']);
            }
            $this->event($order, $locked, $actor, $from, $action, $data['note'] ?? null);
            $this->recomputeParentStatus($order->fresh(), $actor);
        });

        $subOrder = $subOrder->fresh(['items', 'vendor', 'order.customer']);
        if ($action === 'shipped') {
            $subOrder->order->customer->notify(new ShopNotification('order_shipped', [
                'reference' => $subOrder->order->reference, 'tracking' => $subOrder->tracking_number ?? '',
            ], '/shop/orders/'.$subOrder->order->uuid));
        }
        if ($action === 'delivered') {
            $subOrder->order->customer->notify(new ShopNotification('order_delivered', [
                'reference' => $subOrder->order->reference,
            ], '/shop/orders/'.$subOrder->order->uuid));
        }

        return $subOrder;
    }

    private function recomputeParentStatus(ShopOrder $order, ?User $actor): void
    {
        if (in_array($order->status, ['pending_payment', 'cancelled', 'refunded'], true)) {
            return;
        }
        $subs = $order->subOrders()->get();
        $active = $subs->where('status', '!=', 'cancelled');
        if ($active->isEmpty()) {
            $new = 'cancelled';
        } elseif ($active->every(fn ($s) => in_array($s->status, ['delivered', 'returned'], true))) {
            $new = $active->every(fn ($s) => $s->status === 'returned') ? 'returned' : 'delivered';
        } elseif ($active->contains('status', 'shipped')) {
            $new = 'shipped';
        } elseif ($active->contains('status', 'processing')) {
            $new = 'processing';
        } else {
            $new = 'confirmed';
        }
        if ($new !== $order->status) {
            $from = $order->status;
            $update = ['status' => $new];
            if ($new === 'delivered' && ! $order->delivered_at) {
                $update['delivered_at'] = now();
            }
            if ($new === 'cancelled' && ! $order->cancelled_at) {
                $update['cancelled_at'] = now();
            }
            $order->update($update);
            $this->event($order, null, $actor, $from, $new, null);
        }
    }

    // ---- Returns & refunds ------------------------------------------------------

    public function requestReturn(ShopOrder $order, User $customer, array $items, string $reason): ShopReturn
    {
        if ($order->status !== 'delivered' || ! $order->delivered_at) {
            throw new ShopException('shop_return_not_allowed', __('app.shop.errors.return_not_allowed'));
        }
        if ($order->delivered_at->addDays($this->pricing->returnWindowDays())->isPast()) {
            throw new ShopException('shop_return_window_closed', __('app.shop.errors.return_window_closed'));
        }
        $validated = $this->validateRefundItems($order, $items);

        $return = ShopReturn::create([
            'uuid' => (string) Str::uuid(),
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'reason' => $reason,
            'status' => 'requested',
            'items' => collect($validated)->map(fn ($v) => ['order_item_id' => $v['item']->id, 'quantity' => $v['quantity']])->all(),
        ]);
        $this->event($order, null, $customer, $order->status, $order->status, 'return_requested');
        $this->notifyAdmins('return_requested', $order, '/admin/shop/orders');

        return $return;
    }

    /** Admin return review: approve|reject|received (received restocks + refunds). */
    public function reviewReturn(ShopReturn $return, User $admin, string $action, ?string $note = null): ShopReturn
    {
        $allowed = [
            'approve' => ['requested'],
            'reject' => ['requested'],
            'received' => ['approved'],
        ];
        if (! isset($allowed[$action]) || ! in_array($return->status, $allowed[$action], true)) {
            throw new ShopException('shop_invalid_transition', __('app.shop.errors.invalid_transition'));
        }

        DB::transaction(function () use ($return, $admin, $action, $note) {
            $locked = ShopReturn::query()->whereKey($return->id)->lockForUpdate()->firstOrFail();
            $order = ShopOrder::query()->whereKey($locked->order_id)->lockForUpdate()->firstOrFail();

            if ($action === 'received') {
                $items = $this->validateRefundItems($order, $locked->items);
                $refund = $this->refundItems($order, $items, $admin, 'return:'.$locked->uuid, $note ?: 'return_received', restock: true, returnId: $locked->id);
                $locked->update([
                    'status' => 'refunded', 'received_at' => now(),
                    'refund_paisa' => $refund->amount_paisa,
                    'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'resolution_note' => $note,
                ]);
                // Mark sub-orders fully returned where every unit came back.
                foreach ($order->subOrders()->with('items')->get() as $sub) {
                    if ($sub->items->every(fn ($i) => $i->refunded_quantity >= $i->quantity) && $sub->status === 'delivered') {
                        $sub->update(['status' => 'returned']);
                    }
                }
                $this->recomputeParentStatus($order->fresh(), $admin);
            } else {
                $locked->update([
                    'status' => $action === 'approve' ? 'approved' : 'rejected',
                    'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'resolution_note' => $note,
                ]);
            }
            $this->audit->log('shop.return_'.$action, $locked, ['note' => $note], actor: $admin);
            $this->event($order, null, $admin, $order->status, $order->status, 'return_'.$action);
        });

        $return = $return->fresh('order.customer');
        $return->order->customer->notify(new ShopNotification('return_'.$action, [
            'reference' => $return->order->reference,
            'amount' => number_format($return->refund_paisa / 100, 2),
        ], '/shop/orders/'.$return->order->uuid));

        return $return;
    }

    /**
     * Admin refund: by items (precise) or by amount (allocated across
     * remaining line value). Partial/full, ledger reversal with vendor
     * clawback. Idempotent per key.
     */
    public function adminRefund(ShopOrder $order, User $admin, array $data): ShopOrderRefund
    {
        $key = $data['idempotency_key'] ?? 'admin-refund:'.$order->uuid.':'.Str::uuid();
        if ($existing = ShopOrderRefund::query()->where('idempotency_key', $key)->first()) {
            return $existing;
        }
        if (! in_array($order->payment_status, ['paid', 'cod_collected', 'partially_refunded'], true)) {
            throw new ShopException('shop_order_not_refundable', __('app.shop.errors.order_not_refundable'));
        }

        return DB::transaction(function () use ($order, $admin, $data, $key) {
            $locked = ShopOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! empty($data['items'])) {
                $items = $this->validateRefundItems($locked, $data['items']);
            } else {
                $amount = (int) ($data['amount_paisa'] ?? 0);
                if ($amount <= 0 || $amount > $locked->total_paisa - $locked->refunded_paisa) {
                    throw new ShopException('shop_refund_out_of_range', __('app.shop.errors.refund_out_of_range'));
                }
                $items = $this->itemsForAmount($locked, $amount);
            }
            $refund = $this->refundItems(
                $locked, $items, $admin, $key, $data['reason'] ?? 'admin_refund',
                restock: (bool) ($data['restock'] ?? false),
                includeShippingForSubOrders: ($data['include_shipping'] ?? false)
                    ? $locked->subOrders()->pluck('id')->all() : [],
            );
            $this->audit->log('shop.order_refunded_admin', $locked, ['amount_paisa' => $refund->amount_paisa, 'reason' => $data['reason'] ?? null], actor: $admin);
            $locked->customer->notify(new ShopNotification('refund_issued', [
                'reference' => $locked->reference, 'amount' => number_format($refund->amount_paisa / 100, 2),
            ], '/shop/orders/'.$locked->uuid));

            return $refund;
        });
    }

    /** Refund every remaining unit (+ shipping) — full cancellation path. */
    private function refundRemaining(ShopOrder $order, User $actor, string $key, string $reason, bool $includeShipping): ?ShopOrderRefund
    {
        $items = $order->items()->get()
            ->filter(fn ($i) => $i->refunded_quantity < $i->quantity)
            ->map(fn ($i) => ['item' => $i, 'quantity' => $i->quantity - $i->refunded_quantity])->all();
        if ($items === []) {
            return null;
        }

        return $this->refundItems($order, $items, $actor, $key, $reason, restock: false,
            includeShippingForSubOrders: $includeShipping ? $order->subOrders()->pluck('id')->all() : []);
    }

    /**
     * Core refund: per item, refund the after-discount line share;
     * commission reverses proportionally from the snapshot; vendor net
     * (+ shipping share when the whole sub-order is refunded and
     * requested) is clawed back from pending/available earnings with
     * any shortfall booked as a receivable. Customer is credited to
     * wallet available. Caller holds the order row lock.
     *
     * @param  array<int, array{item: ShopOrderItem, quantity: int}>  $items
     */
    private function refundItems(ShopOrder $order, array $items, User $actor, string $key, string $reason, bool $restock, array $includeShippingForSubOrders = [], ?int $returnId = null): ShopOrderRefund
    {
        if ($existing = ShopOrderRefund::query()->where('idempotency_key', $key)->first()) {
            return $existing;
        }
        $wasPaid = in_array($order->payment_status, ['paid', 'cod_collected', 'partially_refunded'], true);

        // Per-item amounts with cumulative rounding so refunding the
        // last unit refunds exactly the remaining line value.
        $perSub = [];
        $totalRefund = 0;
        foreach ($items as $entry) {
            $item = ShopOrderItem::query()->whereKey($entry['item']->id)->lockForUpdate()->firstOrFail();
            $qty = min($entry['quantity'], $item->quantity - $item->refunded_quantity);
            if ($qty <= 0) {
                continue;
            }
            $isLastUnits = ($item->refunded_quantity + $qty) >= $item->quantity;
            $amount = $isLastUnits
                ? $item->netLinePaisa() - $item->refunded_paisa
                : (int) round($item->netLinePaisa() * $qty / $item->quantity);
            $commissionReversal = $isLastUnits
                ? $item->commission_paisa - (int) round($item->commission_paisa * $item->refunded_quantity / max(1, $item->quantity))
                : (int) round($item->commission_paisa * $qty / $item->quantity);
            $commissionReversal = max(0, min($commissionReversal, $amount));

            $perSub[$item->sub_order_id]['items'][] = [
                'item' => $item, 'quantity' => $qty, 'amount' => $amount, 'commission_reversal' => $commissionReversal,
            ];
            $perSub[$item->sub_order_id]['amount'] = ($perSub[$item->sub_order_id]['amount'] ?? 0) + $amount;
            $perSub[$item->sub_order_id]['commission'] = ($perSub[$item->sub_order_id]['commission'] ?? 0) + $commissionReversal;
            $totalRefund += $amount;
        }

        // Shipping share refunded only when the sub-order is fully
        // refunded (all units) and the caller asked for it.
        foreach ($perSub as $subId => &$group) {
            $group['shipping'] = 0;
            if (! in_array($subId, $includeShippingForSubOrders, true)) {
                continue;
            }
            $sub = ShopSubOrder::query()->whereKey($subId)->lockForUpdate()->firstOrFail();
            $meta = $sub->metadata ?? [];
            if (! empty($meta['shipping_refunded'])) {
                continue;
            }
            $refundingIds = collect($group['items'])->map(fn ($e) => $e['item']->id)->all();
            $allUnits = $sub->items()->get()->every(function ($i) use ($group, $refundingIds) {
                $extra = collect($group['items'])->firstWhere('item.id', $i->id)['quantity'] ?? 0;

                return $i->refunded_quantity + $extra >= $i->quantity;
            });
            if ($allUnits && $sub->shipping_share_paisa > 0) {
                $group['shipping'] = $sub->shipping_share_paisa;
                $group['amount'] += $sub->shipping_share_paisa;
                $totalRefund += $sub->shipping_share_paisa;
                $meta['shipping_refunded'] = true;
                $sub->update(['metadata' => $meta]);
            }
        }
        unset($group);

        if ($totalRefund <= 0) {
            throw new ShopException('shop_refund_out_of_range', __('app.shop.errors.refund_out_of_range'));
        }

        $breakdown = [];
        foreach ($perSub as $subId => $group) {
            $sub = ShopSubOrder::query()->with('vendor.user')->whereKey($subId)->firstOrFail();
            $journalId = null;
            $receivable = 0;
            if ($wasPaid && $group['amount'] > 0) {
                $result = $this->wallets->refundConsultation(
                    $order->customer, $sub->vendor->user,
                    $group['amount'], $group['commission'],
                    $key.':sub:'.$subId,
                    ShopSubOrder::class, $subId, $actor, $order->currency,
                );
                $journalId = $result['journal']->id;
                $receivable = $result['receivable_paisa'];
            }
            foreach ($group['items'] as $entry) {
                $entry['item']->update([
                    'refunded_quantity' => $entry['item']->refunded_quantity + $entry['quantity'],
                    'refunded_paisa' => $entry['item']->refunded_paisa + $entry['amount'],
                ]);
                if ($restock && $entry['item']->variant_id) {
                    $variant = ShopProductVariant::query()->whereKey($entry['item']->variant_id)->lockForUpdate()->first();
                    if ($variant) {
                        $variant->increment('stock_quantity', $entry['quantity']);
                        $this->logInventory($variant->fresh(), 'return', $entry['quantity'], 0, $actor, $order->reference);
                    }
                }
            }
            $sub->increment('refunded_paisa', $group['amount']);
            $breakdown[] = [
                'sub_order_id' => $subId, 'vendor_id' => $sub->vendor_id,
                'amount_paisa' => $group['amount'], 'commission_reversed_paisa' => $group['commission'],
                'shipping_paisa' => $group['shipping'], 'receivable_paisa' => $receivable,
                'journal_entry_id' => $journalId,
            ];
        }

        $refund = ShopOrderRefund::create([
            'uuid' => (string) Str::uuid(),
            'order_id' => $order->id, 'return_id' => $returnId,
            'amount_paisa' => $totalRefund, 'reason' => $reason,
            'breakdown' => $breakdown, 'idempotency_key' => $key,
            'created_by' => $actor->id,
        ]);

        $order->increment('refunded_paisa', $totalRefund);
        $order->refresh();
        if ($wasPaid) {
            $order->update([
                'payment_status' => $order->refunded_paisa >= $order->total_paisa ? 'refunded' : 'partially_refunded',
                'status' => ($order->refunded_paisa >= $order->total_paisa && ! in_array($order->status, ['cancelled', 'delivered', 'returned'], true))
                    ? 'refunded' : $order->status,
            ]);
        }
        $this->event($order, null, $actor, $order->status, $order->status, 'refund_issued');

        return $refund;
    }

    // ---- Expiry -----------------------------------------------------------------

    /** Expire unpaid orders past reservation expiry: release + cancel. */
    public function expireStaleOrders(): int
    {
        $count = 0;
        ShopOrder::query()->where('status', 'pending_payment')
            ->whereNotNull('reservation_expires_at')->where('reservation_expires_at', '<', now())
            ->orderBy('id')->chunkById(50, function ($orders) use (&$count) {
                foreach ($orders as $order) {
                    $this->expireOrder($order);
                    $count++;
                }
            });

        return $count;
    }

    public function expireOrder(ShopOrder $order): void
    {
        DB::transaction(function () use ($order) {
            $locked = ShopOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending_payment') {
                return;
            }
            $this->releaseReservations($locked, null, expired: true);
            $this->coupons->releaseForOrder($locked);
            $locked->subOrders()->update(['status' => 'cancelled', 'cancelled_at' => now()]);
            $locked->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancellation_reason' => 'payment_expired', 'reservation_expires_at' => null]);
            $this->event($locked, null, null, 'pending_payment', 'cancelled', 'payment_expired');
        });
        $order->customer->notify(new ShopNotification('order_expired', [
            'reference' => $order->reference,
        ], '/shop/orders/'.$order->uuid));
    }

    // ---- Capture internals --------------------------------------------------------

    private function captureFromWallet(ShopOrder $order, User $customer): void
    {
        if ($order->total_paisa === 0) {
            $this->markPaid($order);

            return;
        }
        $wallet = $this->wallets->customerWallet($customer, $order->currency);
        $lockedWallet = \App\Modules\Finance\Models\Wallet::query()->whereKey($wallet->id)->lockForUpdate()->firstOrFail();
        $promoFirst = (bool) $this->settings->get('finance.promo_first', true);
        $promoPart = $promoFirst ? min($lockedWallet->promo_paisa, $order->total_paisa) : 0;
        $availablePart = $order->total_paisa - $promoPart;
        if ($lockedWallet->available_paisa < $availablePart) {
            throw new InsufficientFundsException('available');
        }
        $lines = [];
        if ($availablePart > 0) {
            $lines[] = ['account' => '2000', 'wallet' => $lockedWallet, 'bucket' => 'available', 'debit' => $availablePart, 'memo' => 'AstroShop order '.$order->reference];
        }
        if ($promoPart > 0) {
            $lines[] = ['account' => '2020', 'wallet' => $lockedWallet, 'bucket' => 'promo', 'debit' => $promoPart, 'memo' => 'AstroShop order '.$order->reference];
        }
        $this->capture($order, $lines, 'shop:pay:'.$order->uuid);
        $this->markPaid($order);
    }

    /**
     * Balanced capture journal: debit lines supplied by the caller,
     * credits split per vendor (pending earnings) + commission (4000).
     * Idempotent via journal key; earnings created once per sub-order.
     */
    private function capture(ShopOrder $order, array $debitLines, string $idempotencyKey): ?JournalEntry
    {
        if ($order->total_paisa === 0) {
            return null;
        }
        if ($existing = JournalEntry::query()->where('idempotency_key', $idempotencyKey)->first()) {
            return $existing;
        }

        $lines = $debitLines;
        $subOrders = $order->subOrders()->with('vendor.user')->get();
        $earningsWallets = [];
        foreach ($subOrders as $sub) {
            if ($sub->vendor_net_paisa > 0) {
                $earningsWallets[$sub->id] = $this->wallets->earningsWallet($sub->vendor->user, $order->currency);
                $lines[] = ['account' => '2010', 'wallet' => $earningsWallets[$sub->id], 'bucket' => 'pending', 'credit' => $sub->vendor_net_paisa, 'memo' => 'AstroShop vendor earnings (pending) '.$sub->reference];
            }
        }
        $commissionTotal = (int) $subOrders->sum('commission_paisa');
        if ($commissionTotal > 0) {
            $lines[] = ['account' => '4000', 'credit' => $commissionTotal, 'memo' => 'AstroShop commission '.$order->reference];
        }

        $entry = $this->ledger->post($lines, $idempotencyKey, $order->currency, [
            'type' => 'shop_order_payment',
            'description' => 'AstroShop order '.$order->reference,
            'reference_type' => ShopOrder::class,
            'reference_id' => $order->id,
            'metadata' => ['payment_method' => $order->payment_method, 'total_paisa' => $order->total_paisa],
        ]);

        foreach ($subOrders as $sub) {
            $gross = $sub->subtotal_paisa + $sub->shipping_share_paisa;
            if ($gross <= 0 || $sub->earning_id) {
                continue;
            }
            $earning = AstrologerEarning::query()->firstOrCreate(
                ['idempotency_key' => 'shop:earning:'.$sub->uuid],
                [
                    'uuid' => (string) Str::uuid(),
                    'astrologer_profile_id' => null,
                    'wallet_id' => ($earningsWallets[$sub->id] ?? $this->wallets->earningsWallet($sub->vendor->user, $order->currency))->id,
                    'reference_type' => ShopSubOrder::class,
                    'reference_id' => $sub->id,
                    'service' => 'astroshop',
                    'gross_paisa' => $gross,
                    'commission_paisa' => $sub->commission_paisa,
                    'net_paisa' => $sub->vendor_net_paisa,
                    'currency' => $order->currency,
                    'status' => 'pending',
                    'available_at' => now()->addDays($this->pricing->earningSettlementDays()),
                    'journal_entry_id' => $entry->id,
                    'metadata' => ['shop_order_reference' => $order->reference, 'vendor_id' => $sub->vendor_id],
                ],
            );
            if ($earning->wasRecentlyCreated) {
                $sub->update(['earning_id' => $earning->id]);
                $bps = $sub->items()->first()?->commission_percent_bps;
                $this->commission->record([
                    'rule' => null, 'scope' => 'shop_snapshot', 'percent_bps' => $bps,
                    'commission_paisa' => $sub->commission_paisa, 'net_paisa' => $sub->vendor_net_paisa,
                    'snapshot' => [
                        'scope' => 'shop_snapshot', 'gross_paisa' => $gross,
                        'commission_paisa' => $sub->commission_paisa, 'net_paisa' => $sub->vendor_net_paisa,
                        'sub_order_reference' => $sub->reference, 'vendor_id' => $sub->vendor_id,
                    ],
                ], $earning->id, null, 'astroshop', $order->currency, $entry->id);
            }
        }

        return $entry;
    }

    private function markPaid(ShopOrder $order): void
    {
        $order->update([
            'status' => 'confirmed', 'payment_status' => 'paid',
            'paid_at' => now(), 'confirmed_at' => $order->confirmed_at ?? now(),
            'reservation_expires_at' => null,
        ]);
        $order->subOrders()->where('status', 'pending')->update(['status' => 'confirmed']);
        $order->reservations()->where('status', 'active')->update(['expires_at' => null]);
        $this->issueInvoice($order);
        $this->event($order, null, $order->customer, 'pending_payment', 'confirmed', 'payment_captured');
    }

    /** Order invoice/receipt reusing the Finance invoices table. */
    public function issueInvoice(ShopOrder $order): Invoice
    {
        if ($order->invoice_id && $invoice = Invoice::find($order->invoice_id)) {
            return $invoice;
        }
        $prefix = (string) $this->settings->get('finance.invoice_prefix', 'AA');
        $invoice = Invoice::create([
            'number' => $prefix.'-TMP-SHOP-'.$order->uuid,
            'user_id' => $order->customer_id,
            'payment_id' => $order->payment_id,
            'subtotal_paisa' => $order->subtotal_paisa - $order->discount_paisa,
            'tax_paisa' => 0,
            'total_paisa' => $order->total_paisa,
            'currency' => $order->currency,
            'status' => 'paid',
            'snapshot' => [
                'shop_order_reference' => $order->reference,
                'shop_order_uuid' => $order->uuid,
                'payment_method' => $order->payment_method,
                'subtotal_paisa' => $order->subtotal_paisa,
                'discount_paisa' => $order->discount_paisa,
                'shipping_paisa' => $order->shipping_paisa,
                'total_paisa' => $order->total_paisa,
                'currency' => $order->currency,
                'customer_name' => $order->recipient_name,
                'address' => [
                    'province' => $order->province, 'district' => $order->district,
                    'municipality' => $order->municipality, 'ward' => $order->ward,
                    'street' => $order->street, 'phone' => $order->phone,
                ],
                'items' => $order->items()->get()->map(fn ($i) => [
                    'name' => $i->product_name_snapshot, 'variant' => $i->variant_name_snapshot,
                    'sku' => $i->sku_snapshot, 'quantity' => $i->quantity,
                    'unit_price_paisa' => $i->unit_price_paisa, 'line_total_paisa' => $i->line_total_paisa,
                ])->all(),
                'issued_at' => now()->toIso8601String(),
            ],
            'issued_at' => now(),
        ]);
        $invoice->update(['number' => sprintf('%s-SHOP-%s-%06d', $prefix, now()->format('Ymd'), $invoice->id)]);
        $order->update(['invoice_id' => $invoice->id]);

        return $invoice;
    }

    // ---- Stock helpers --------------------------------------------------------------

    private function releaseReservations(ShopOrder $order, ?User $actor, bool $expired = false): void
    {
        foreach ($order->reservations()->where('status', 'active')->lockForUpdate()->get() as $reservation) {
            $variant = ShopProductVariant::query()->whereKey($reservation->variant_id)->lockForUpdate()->first();
            if ($variant) {
                $variant->decrement('reserved_quantity', min($reservation->quantity, $variant->reserved_quantity));
                $this->logInventory($variant->fresh(), 'release', 0, -$reservation->quantity, $actor, $order->reference);
            }
            $reservation->update(['status' => $expired ? 'expired' : 'released']);
        }
    }

    private function releaseReservationForItem(ShopOrder $order, ShopOrderItem $item, ?User $actor): void
    {
        if (! $item->variant_id) {
            return;
        }
        $reservation = ShopStockReservation::query()->where('order_id', $order->id)
            ->where('variant_id', $item->variant_id)->where('status', 'active')->lockForUpdate()->first();
        if (! $reservation) {
            return;
        }
        $variant = ShopProductVariant::query()->whereKey($item->variant_id)->lockForUpdate()->first();
        if ($variant) {
            $variant->decrement('reserved_quantity', min($reservation->quantity, $variant->reserved_quantity));
            $this->logInventory($variant->fresh(), 'release', 0, -$reservation->quantity, $actor, $order->reference);
        }
        $reservation->update(['status' => 'released']);
    }

    private function fulfillReservationForItem(ShopOrder $order, ShopOrderItem $item, ?User $actor): void
    {
        if (! $item->variant_id) {
            return;
        }
        $reservation = ShopStockReservation::query()->where('order_id', $order->id)
            ->where('variant_id', $item->variant_id)->where('status', 'active')->lockForUpdate()->first();
        $variant = ShopProductVariant::query()->whereKey($item->variant_id)->lockForUpdate()->first();
        if (! $variant) {
            return;
        }
        if (! $reservation) {
            return; // already fulfilled/released — never decrement twice
        }
        $quantity = $reservation->quantity;
        $variant->update([
            'stock_quantity' => max(0, $variant->stock_quantity - $quantity),
            'reserved_quantity' => max(0, $variant->reserved_quantity - $quantity),
        ]);
        $this->logInventory($variant->fresh(), 'fulfillment', -$quantity, -$quantity, $actor, $order->reference);
        $reservation->update(['status' => 'fulfilled']);
    }

    private function logInventory(ShopProductVariant $variant, string $type, int $stockDelta, int $reservedDelta, ?User $actor, ?string $reference): void
    {
        ShopInventoryLog::create([
            'variant_id' => $variant->id,
            'vendor_id' => $variant->product?->vendor_id,
            'actor_id' => $actor?->id,
            'type' => $type,
            'stock_delta' => $stockDelta,
            'reserved_delta' => $reservedDelta,
            'stock_after' => $variant->stock_quantity,
            'reserved_after' => $variant->reserved_quantity,
            'reference' => $reference,
            'created_at' => now(),
        ]);
    }

    // ---- Misc helpers -----------------------------------------------------------------

    /** @return array<int,int> variant_id => quantity */
    private function requestedItems(array $data, ?ShopCart $cart): array
    {
        $requested = [];
        if (! empty($data['items'])) {
            foreach ($data['items'] as $item) {
                $variantId = (int) $item['variant_id'];
                $requested[$variantId] = ($requested[$variantId] ?? 0) + max(1, (int) $item['quantity']);
            }
        } elseif ($cart) {
            foreach ($cart->items as $item) {
                $requested[$item->variant_id] = ($requested[$item->variant_id] ?? 0) + $item->quantity;
            }
        }

        return $requested;
    }

    /** Largest-remainder allocation so line discounts sum exactly. */
    private function allocateDiscount(array &$lines, int $discount): void
    {
        foreach ($lines as &$line) {
            $line['discount'] = 0;
        }
        unset($line);
        if ($discount <= 0) {
            return;
        }
        $subtotal = collect($lines)->sum('line_total');
        if ($subtotal <= 0) {
            return;
        }
        $remainders = [];
        $allocated = 0;
        foreach ($lines as $i => &$line) {
            $exact = $discount * $line['line_total'] / $subtotal;
            $line['discount'] = (int) floor($exact);
            $allocated += $line['discount'];
            $remainders[$i] = $exact - $line['discount'];
        }
        unset($line);
        arsort($remainders);
        foreach (array_keys($remainders) as $i) {
            if ($allocated >= $discount) {
                break;
            }
            $lines[$i]['discount']++;
            $allocated++;
        }
    }

    /** @return array<int, array{item: ShopOrderItem, quantity: int}> */
    private function validateRefundItems(ShopOrder $order, array $items): array
    {
        $validated = [];
        foreach ($items as $entry) {
            $itemId = (int) ($entry['order_item_id'] ?? $entry['item_id'] ?? 0);
            $quantity = (int) ($entry['quantity'] ?? 0);
            $item = $order->items()->whereKey($itemId)->first();
            if (! $item || $quantity <= 0 || $quantity > $item->quantity - $item->refunded_quantity) {
                throw new ShopException('shop_refund_out_of_range', __('app.shop.errors.refund_out_of_range'));
            }
            $validated[] = ['item' => $item, 'quantity' => $quantity];
        }
        if ($validated === []) {
            throw new ShopException('shop_refund_out_of_range', __('app.shop.errors.refund_out_of_range'));
        }

        return $validated;
    }

    /**
     * Convert an amount refund into whole-unit item refunds (greedy by
     * remaining line value). Amounts that do not align to units refund
     * the closest whole units without exceeding the requested amount,
     * unless it is the full remaining total.
     */
    private function itemsForAmount(ShopOrder $order, int $amount): array
    {
        $remainingTotal = $order->total_paisa - $order->refunded_paisa;
        $items = [];
        $remaining = $amount;
        foreach ($order->items()->orderBy('id')->get() as $item) {
            $unitsLeft = $item->quantity - $item->refunded_quantity;
            if ($unitsLeft <= 0 || $remaining <= 0) {
                continue;
            }
            if ($amount >= $remainingTotal) {
                $items[] = ['item' => $item, 'quantity' => $unitsLeft];
                continue;
            }
            $unitValue = $item->netLinePaisa() / $item->quantity;
            $units = $unitValue > 0 ? min($unitsLeft, (int) floor($remaining / $unitValue)) : 0;
            if ($units > 0) {
                $items[] = ['item' => $item, 'quantity' => $units];
                $remaining -= (int) round($item->netLinePaisa() * $units / $item->quantity);
            }
        }
        if ($items === []) {
            throw new ShopException('shop_refund_out_of_range', __('app.shop.errors.refund_out_of_range'));
        }

        return $items;
    }

    public function loadOrder(ShopOrder $order): ShopOrder
    {
        return $order->fresh(['items.vendor', 'subOrders.vendor', 'subOrders.items', 'events', 'returns', 'refunds', 'customer', 'invoice']);
    }

    private function event(ShopOrder $order, ?ShopSubOrder $subOrder, ?User $actor, ?string $from, string $to, ?string $note): void
    {
        ShopOrderEvent::create([
            'order_id' => $order->id,
            'sub_order_id' => $subOrder?->id,
            'actor_id' => $actor?->id,
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note,
            'created_at' => now(),
        ]);
    }

    private function notifyOrderPlaced(ShopOrder $order): void
    {
        $order = $this->loadOrder($order);
        $data = ['reference' => $order->reference, 'amount' => number_format($order->total_paisa / 100, 2)];
        $order->customer->notify(new ShopNotification(
            $order->status === 'pending_payment' ? 'order_placed_pending' : 'order_placed',
            $data, '/shop/orders/'.$order->uuid,
        ));
        foreach ($order->subOrders as $sub) {
            $sub->vendor?->user?->notify(new ShopNotification('vendor_new_order', $data, '/shop/vendor'));
        }
    }

    private function notifyOrderPaid(ShopOrder $order): void
    {
        $data = ['reference' => $order->reference, 'amount' => number_format($order->total_paisa / 100, 2)];
        $order->customer->notify(new ShopNotification('order_paid', $data, '/shop/orders/'.$order->uuid));
        foreach ($order->subOrders as $sub) {
            $sub->vendor?->user?->notify(new ShopNotification('vendor_order_paid', $data, '/shop/vendor'));
        }
    }

    private function notifyOrderCancelled(ShopOrder $order): void
    {
        $data = ['reference' => $order->reference, 'amount' => number_format($order->refunded_paisa / 100, 2)];
        $order->customer->notify(new ShopNotification('order_cancelled', $data, '/shop/orders/'.$order->uuid));
        foreach ($order->subOrders as $sub) {
            $sub->vendor?->user?->notify(new ShopNotification('vendor_order_cancelled', $data, '/shop/vendor'));
        }
    }

    private function notifyAdmins(string $key, ShopOrder $order, string $url): void
    {
        User::query()->whereHas('roles', fn ($q) => $q->whereIn('slug', ['super_admin', 'admin']))
            ->each(fn (User $admin) => $admin->notify(new ShopNotification($key, [
                'reference' => $order->reference,
            ], $url)));
    }
}
