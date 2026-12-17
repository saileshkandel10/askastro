<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

use App\Jobs\ExpireStalePaymentsJob;
use App\Jobs\ExpireWalletHoldsJob;
use App\Jobs\SettleEarningsJob;
use Illuminate\Support\Facades\Schedule;

// Phase 3 finance: payment expiry + re-verification, earnings settlement,
// wallet hold expiry, nightly reconciliation check.
Schedule::job(new ExpireStalePaymentsJob)->everyFiveMinutes();
Schedule::job(new SettleEarningsJob)->hourly();
Schedule::job(new ExpireWalletHoldsJob)->everyTenMinutes();
Schedule::command('finance:reconcile')->dailyAt('02:30');

use App\Modules\Consultations\Jobs\ConnectingTimeoutJob;
use App\Modules\Consultations\Jobs\ConsultationBillingTickJob;
use App\Modules\Consultations\Jobs\ExpireConsultationRequestsJob;
use App\Modules\Consultations\Jobs\HeartbeatMonitorJob;
use App\Modules\Consultations\Jobs\ScheduledConsultationReminderJob;

// Phase 4 consultations: per-minute billing tick (also low-balance +
// insufficient-balance/cap auto-end), request expiry, connecting timeout,
// heartbeat monitor, scheduled reminders. All jobs are idempotent.
Schedule::job(new ConsultationBillingTickJob)->everyMinute()->withoutOverlapping();
Schedule::job(new ExpireConsultationRequestsJob)->everyMinute()->withoutOverlapping();
Schedule::job(new ConnectingTimeoutJob)->everyMinute()->withoutOverlapping();
Schedule::job(new HeartbeatMonitorJob)->everyMinute()->withoutOverlapping();
Schedule::job(new ScheduledConsultationReminderJob)->everyMinute()->withoutOverlapping();

use App\Modules\Stories\Services\StoryService;

// Phase 6 stories: prune expired story media (public scope already hides them).
Schedule::call(fn () => app(StoryService::class)->pruneExpired())
    ->name('stories-prune-expired')->hourly()->withoutOverlapping();

use App\Modules\Puja\Jobs\PujaAutoConfirmJob;

// Phase 7 e-Puja: auto-confirm completed bookings after the dispute window.
Schedule::job(new PujaAutoConfirmJob)->hourly()->withoutOverlapping();

use App\Modules\Shop\Jobs\ExpireShopOrdersJob;

// Phase 8 AstroShop: release expired stock reservations / unpaid orders.
Schedule::job(new ExpireShopOrdersJob)->everyFiveMinutes()->withoutOverlapping();

// Phase 10: membership expiry + scheduled blog publishing (idempotent).
Schedule::call(fn () => app(\App\Modules\Marketing\Services\MembershipService::class)->expireDue())
    ->name('memberships-expire')->hourly()->withoutOverlapping();
Schedule::call(fn () => app(\App\Modules\Cms\Services\CmsService::class)->publishDuePosts())
    ->name('blog-publish-due')->everyFiveMinutes()->withoutOverlapping();

// Phase 11 ops: Horizon metrics snapshots + failed/batch pruning.
// Failed jobs remain visible in Horizon + /api/v1/health counts for 7
// days before pruning; investigate before they age out.
Schedule::command('horizon:snapshot')->everyFiveMinutes();
Schedule::command('queue:prune-batches --hours=48')->daily();
Schedule::command('queue:prune-failed --hours=168')->weekly();
