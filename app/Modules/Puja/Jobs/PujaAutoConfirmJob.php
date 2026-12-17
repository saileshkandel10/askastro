<?php

namespace App\Modules\Puja\Jobs;

use App\Modules\Puja\Models\PujaBooking;
use App\Modules\Puja\Services\PujaBookingService;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Auto-confirm completed e-Puja bookings once the dispute window has
 * passed without a dispute: captures the wallet hold to the provider
 * (+ commission). Idempotent via the capture idempotency key.
 */
class PujaAutoConfirmJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(PujaBookingService $bookings, SettingsService $settings): int
    {
        $windowHours = (int) $settings->get('puja.dispute_window_hours', 72);
        $due = PujaBooking::query()
            ->where('status', 'COMPLETED')
            ->whereNull('customer_confirmed_at')
            ->where('completed_at', '<=', now()->subHours($windowHours))
            ->limit(200)->get();

        $count = 0;
        foreach ($due as $booking) {
            $bookings->autoConfirm($booking);
            $count++;
        }

        return $count;
    }
}
