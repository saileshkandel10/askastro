<?php
namespace App\Modules\Shop\Listeners;
use App\Modules\Finance\Events\PaymentCompleted;
use App\Modules\Shop\Services\ShopOrderService;
/**
 * A verified gateway payment credited the customer's wallet; settle
 * the linked AstroShop order from that balance. Never throws: if the
 * order expired meanwhile the funds stay in the wallet.
 */
class SettleShopGatewayPayment
{
    public function __construct(private readonly ShopOrderService $orders) {}
    public function handle(PaymentCompleted $event): void
    {
        $payment = $event->payment;
        if ($payment->purpose !== 'shop_order') return;
        $uuid = $payment->metadata['shop_order_uuid'] ?? null;
        if ($uuid && $payment->user) {
            $this->orders->settleGatewayPayment((string) $uuid, $payment->user);
        }
    }
}
