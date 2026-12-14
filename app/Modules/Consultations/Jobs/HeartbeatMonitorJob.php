<?php

namespace App\Modules\Consultations\Jobs;

use App\Modules\Consultations\Services\ConsultationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Fail ACTIVE sessions where both participants have been silent past
 * consultation.heartbeat_timeout_seconds; billing finalizes to the last
 * heartbeat. Idempotent.
 */
class HeartbeatMonitorJob implements ShouldQueue
{
    use Queueable;

    public function handle(ConsultationService $consultations): void
    {
        $consultations->monitorHeartbeats();
    }
}
