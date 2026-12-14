<?php

namespace App\Modules\Consultations\Jobs;

use App\Modules\Consultations\Models\ConsultationSession;
use App\Modules\Consultations\Services\ConsultationBillingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Periodic billing tick for every ACTIVE session (scheduled every
 * minute). Duplicate/overlapping runs are no-ops per period thanks to
 * the unique (session, period_index) log + capture idempotency keys.
 * Also drives low-balance warnings and insufficient-balance / cap
 * auto-ends inside ConsultationBillingService::tick().
 */
class ConsultationBillingTickJob implements ShouldQueue
{
    use Queueable;

    public function handle(ConsultationBillingService $billing): void
    {
        ConsultationSession::query()
            ->where('state', ConsultationSession::ACTIVE)
            ->orderBy('id')
            ->chunkById(100, function ($sessions) use ($billing) {
                foreach ($sessions as $session) {
                    $billing->tick($session);
                }
            });
    }
}
