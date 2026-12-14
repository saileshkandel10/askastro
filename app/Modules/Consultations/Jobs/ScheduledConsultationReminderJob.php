<?php

namespace App\Modules\Consultations\Jobs;

use App\Modules\Consultations\Services\ConsultationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Remind both parties about scheduled sessions starting within the hour
 * and ring the astrologer when an unaccepted scheduled session enters
 * its start window. Missed scheduled sessions are expired by
 * ExpireConsultationRequestsJob. Idempotent.
 */
class ScheduledConsultationReminderJob implements ShouldQueue
{
    use Queueable;

    public function handle(ConsultationService $consultations): void
    {
        $consultations->remindScheduled();
    }
}
