<?php
namespace App\Modules\Shop\Jobs;
use App\Modules\Shop\Services\ShopOrderService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
/** Release stock reservations of unpaid AstroShop orders past expiry. */
class ExpireShopOrdersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    public function handle(ShopOrderService $orders): void { $orders->expireStaleOrders(); }
}
