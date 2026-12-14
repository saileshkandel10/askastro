<?php

namespace App\Modules\Consultations\Jobs;

use App\Modules\Consultations\Services\ConsultationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Fail sessions stuck in accepted/connecting past the connecting timeout (releases holds). Idempotent. */
class ConnectingTimeoutJob implements ShouldQueue
{
    use Queueable;

    public function handle(ConsultationService $consultations): void
    {
        $consultations->timeoutConnecting();
    }
}
