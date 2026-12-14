<?php
namespace App\Jobs;
use App\Modules\Finance\Services\WalletService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
class SettleEarningsJob implements ShouldQueue {
    use Queueable;
    public function handle(WalletService $wallets): void { $wallets->settleDueEarnings(); }
}
