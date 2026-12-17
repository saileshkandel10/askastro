<?php

namespace App\Http\Controllers\Web\Shop;

use App\Http\Controllers\Concerns\ShopResponses;
use App\Http\Controllers\Controller;
use App\Modules\Finance\Services\ProviderManager;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Shop\Exceptions\ShopException;
use App\Modules\Shop\Models\ShopOrder;
use App\Modules\Shop\Services\ShopCartService;
use App\Modules\Shop\Services\ShopOrderService;
use App\Modules\Shop\Services\ShopPresenter;
use App\Modules\Shop\Services\ShopValidation;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Customer checkout + orders (IDOR-safe: other customers' orders 404). */
class ShopOrderController extends Controller
{
    use ShopResponses;

    public function __construct(
        private readonly ShopOrderService $orders,
        private readonly ShopCartService $carts,
        private readonly WalletService $wallets,
        private readonly ProviderManager $providers,
    ) {}

    public function store(Request $request)
    {
        $data = $request->validate(ShopValidation::checkout());
        try {
            $cart = empty($data['items']) ? $this->shopCart($request, $this->carts) : null;
            $result = $this->orders->placeOrder($request->user(), $data, $cart);
        } catch (\Throwable $e) {
            return $this->shopFail($request, $e);
        }

        return $this->shopOk($request, [
            'order' => ShopPresenter::order($result['order']),
            'initiation' => $result['initiation'],
        ], '/shop/orders/'.$result['order']->uuid, __('app.shop.messages.order_placed'), 201);
    }

    public function index(Request $request): Response
    {
        $orders = ShopOrder::query()->with(['items', 'subOrders.vendor'])
            ->where('customer_id', $request->user()->id)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest()->paginate(15)->withQueryString();

        return Inertia::render('Shop/Orders/Index', [
            'orders' => collect($orders->items())->map(fn ($o) => ShopPresenter::order($o))->all(),
            'pagination' => ['current_page' => $orders->currentPage(), 'last_page' => $orders->lastPage(), 'total' => $orders->total()],
            'filters' => ['status' => $request->query('status')],
        ]);
    }

    public function show(Request $request, string $uuid): Response
    {
        try {
            $order = $this->ownOrder($request, $uuid);
        } catch (ShopException) {
            abort(404);
        }
        $wallet = $this->wallets->customerWallet($request->user());

        return Inertia::render('Shop/Orders/Show', [
            'order' => ShopPresenter::order($order),
            'wallet' => ['available_paisa' => $wallet->available_paisa, 'promo_paisa' => $wallet->promo_paisa],
            'gateway_providers' => $this->providers->configuredKeys(),
        ]);
    }

    public function pay(Request $request, string $uuid)
    {
        $data = $request->validate([
            'method' => ['required', 'in:wallet,gateway'],
            'provider' => ['nullable', 'string', 'max:40', 'required_if:method,gateway'],
        ]);
        try {
            $order = $this->ownOrder($request, $uuid);
            if ($data['method'] === 'wallet') {
                $order = $this->orders->payWithWallet($order, $request->user());
                $initiation = null;
            } else {
                $result = $this->orders->initiateGateway($order, $request->user(), $data['provider']);
                $order = $result['order'];
                $initiation = $result['initiation'];
            }
        } catch (\Throwable $e) {
            return $this->shopFail($request, $e);
        }

        return $this->shopOk($request, ['order' => ShopPresenter::order($order), 'initiation' => $initiation],
            '/shop/orders/'.$order->uuid, __('app.shop.messages.order_paid'));
    }

    public function cancel(Request $request, string $uuid)
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        try {
            $order = $this->orders->cancelByCustomer($this->ownOrder($request, $uuid), $request->user(), $data['reason'] ?? null);
        } catch (\Throwable $e) {
            return $this->shopFail($request, $e);
        }

        return $this->shopOk($request, ['order' => ShopPresenter::order($order)],
            '/shop/orders/'.$order->uuid, __('app.shop.messages.order_cancelled'));
    }

    public function requestReturn(Request $request, string $uuid)
    {
        $data = $request->validate(ShopValidation::returnRequest());
        try {
            $return = $this->orders->requestReturn($this->ownOrder($request, $uuid), $request->user(), $data['items'], $data['reason']);
        } catch (\Throwable $e) {
            return $this->shopFail($request, $e);
        }

        return $this->shopOk($request, ['return' => ShopPresenter::returnRequest($return)],
            '/shop/orders/'.$uuid, __('app.shop.messages.return_requested'), 201);
    }

    /** Invoice/receipt download (owner or finance/admin staff). */
    public function invoice(Request $request, string $uuid)
    {
        $order = ShopOrder::query()->with('invoice')->where('uuid', $uuid)->first();
        if (! $order) {
            abort(404);
        }
        $user = $request->user();
        if ($order->customer_id !== $user->id && ! $user->hasPermission('shop.orders.view') && ! $user->hasPermission('finance.view')) {
            abort(404);
        }
        if (! $order->invoice) {
            abort(404);
        }
        $invoice = $order->invoice;
        $lines = [
            'ASK ASTRO — AstroShop invoice '.$invoice->number,
            'Order: '.$order->reference,
            'Customer: '.$order->recipient_name,
            'Address: '.$order->street.', Ward '.$order->ward.', '.$order->municipality.', '.$order->district.', '.$order->province,
            'Phone: '.$order->phone,
            '',
        ];
        foreach ($order->items as $item) {
            $lines[] = sprintf('%s (%s) x%d — NPR %s', $item->product_name_snapshot, $item->sku_snapshot, $item->quantity, number_format($item->line_total_paisa / 100, 2));
        }
        $lines[] = '';
        $lines[] = 'Subtotal: NPR '.number_format($order->subtotal_paisa / 100, 2);
        $lines[] = 'Discount: NPR '.number_format($order->discount_paisa / 100, 2);
        $lines[] = 'Shipping: NPR '.number_format($order->shipping_paisa / 100, 2);
        $lines[] = 'Total: NPR '.number_format($order->total_paisa / 100, 2);
        $lines[] = 'Payment: '.$order->payment_method.' ('.$order->payment_status.')';

        return response(implode("\n", $lines), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="invoice-'.$invoice->number.'.txt"',
        ]);
    }

    private function ownOrder(Request $request, string $uuid): ShopOrder
    {
        return ShopOrder::query()->with(['items.vendor', 'subOrders.vendor', 'subOrders.items', 'events', 'returns', 'invoice'])
            ->where('uuid', $uuid)->where('customer_id', $request->user()->id)
            ->firstOr(fn () => throw new ShopException('shop_order_not_found', __('app.shop.errors.order_not_found'), 404));
    }
}
