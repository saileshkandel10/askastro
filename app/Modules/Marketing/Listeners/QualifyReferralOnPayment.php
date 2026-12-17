<?php
namespace App\Modules\Marketing\Listeners;
use App\Modules\Finance\Events\PaymentCompleted;
use App\Modules\Marketing\Services\ReferralService;
use Illuminate\Support\Facades\Schema;
/** Referral qualifying hook: verified wallet recharge. */
class QualifyReferralOnPayment
{
    public function handle(PaymentCompleted $event): void
    {
        if (! Schema::hasTable('referrals')) return;
        $payment = $event->payment;
        if ($payment->user) {
            app(ReferralService::class)->qualify($payment->user, 'recharge', (int) $payment->amount_paisa, 'payment:'.$payment->id);
        }
    }
}
