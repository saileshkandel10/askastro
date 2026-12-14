<?php
namespace App\Jobs;
use App\Modules\Finance\Models\WalletHold;
use App\Modules\Finance\Services\WalletService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
class ExpireWalletHoldsJob implements ShouldQueue {
    use Queueable;
    public function handle(WalletService $wallets): void {
        WalletHold::query()->where('status', 'held')->where('expires_at', '<', now())
            ->orderBy('id')->chunkById(100, function ($holds) use ($wallets) {
                foreach ($holds as $hold) { $wallets->releaseHold($hold, 'Hold expired'); }
            });
    }
}
