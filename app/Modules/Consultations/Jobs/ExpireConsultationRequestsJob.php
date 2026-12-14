<?php

namespace App\Modules\Consultations\Jobs;

use App\Modules\Consultations\Services\ConsultationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Expire unanswered instant/free requests and missed scheduled sessions (releases holds). Idempotent. */
class ExpireConsultationRequestsJob implements ShouldQueue
{
    use Queueable;

    public function handle(ConsultationService $consultations): void
    {
        $consultations->expireStale();
    }
}
