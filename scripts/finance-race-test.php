<?php
/**
 * Concurrent-spending race check (MySQL): two processes try to reserve the
 * full wallet balance at the same time; exactly one must succeed.
 * Usage: DB_DATABASE=ask_astro_testing php scripts/finance-race-test.php
 * Dev/testing databases only — it creates a throwaway user + journal rows.
 */
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\User;
use App\Modules\Finance\Services\WalletService;
use Database\Seeders\FinanceSeeder;
use Illuminate\Support\Facades\DB;

if (DB::connection()->getDriverName() !== 'mysql') {
    fwrite(STDERR, "MySQL required for row-lock race test.\n");
    exit(2);
}
(new FinanceSeeder)->run();
$wallets = app(WalletService::class);
$user = User::factory()->create();
$wallet = $wallets->customerWallet($user);
$wallets->adjust($wallet, 100000, 'race test funds', 'race-fund-'.$user->id);

$pids = [];
foreach ([1, 2] as $i) {
    $pid = pcntl_fork();
    if ($pid === 0) {
        DB::reconnect();
        try {
            app(WalletService::class)->reserve(
                \App\Modules\Finance\Models\Wallet::find($wallet->id),
                100000, 'race-hold-'.$user->id.'-'.$i, 'chat',
            );
            file_put_contents("/tmp/race-{$user->id}-{$i}", 'ok');
        } catch (Throwable $e) {
            file_put_contents("/tmp/race-{$user->id}-{$i}", 'fail:'.class_basename($e));
        }
        exit(0);
    }
    $pids[] = $pid;
}
foreach ($pids as $pid) {
    pcntl_waitpid($pid, $status);
}
$results = [file_get_contents("/tmp/race-{$user->id}-1"), file_get_contents("/tmp/race-{$user->id}-2")];
$wallet->refresh();
echo 'results: '.implode(', ', $results).PHP_EOL;
echo "available={$wallet->available_paisa} reserved={$wallet->reserved_paisa}".PHP_EOL;
$ok = count(array_filter($results, fn ($r) => $r === 'ok')) === 1
    && $wallet->available_paisa === 0 && $wallet->reserved_paisa === 100000;
echo $ok ? "RACE TEST PASSED\n" : "RACE TEST FAILED\n";
exit($ok ? 0 : 1);
