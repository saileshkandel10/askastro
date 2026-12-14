<?php
namespace App\Console\Commands;
use App\Modules\Finance\Services\FinanceReportService;
use Illuminate\Console\Command;
class FinanceReconcileCommand extends Command {
    protected $signature = 'finance:reconcile';
    protected $description = 'Verify wallet cached balances against the immutable journal and check trial balance';
    public function handle(FinanceReportService $reports): int {
        $summary = $reports->reconciliationSummary();
        $this->info("Wallets checked: {$summary['wallets_checked']}, drifted: {$summary['wallets_drifted']}");
        $this->info("Trial balance debits={$summary['trial_balance_debits_paisa']} credits={$summary['trial_balance_credits_paisa']} ok=".($summary['trial_balance_ok'] ? 'yes' : 'NO'));
        foreach ($summary['drift'] as $drift) {
            $this->error('Drift wallet '.$drift['wallet_id'].': '.json_encode($drift['buckets']));
        }
        return ($summary['wallets_drifted'] === 0 && $summary['trial_balance_ok']) ? self::SUCCESS : self::FAILURE;
    }
}
