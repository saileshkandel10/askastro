<?php
namespace App\Jobs;
use App\Modules\Finance\Services\PaymentService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
class ExpireStalePaymentsJob implements ShouldQueue {
    use Queueable;
    public function handle(PaymentService $payments): void { $payments->expireStalePayments(); }
}
