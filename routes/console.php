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
