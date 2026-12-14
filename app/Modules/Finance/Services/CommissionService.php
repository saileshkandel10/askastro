<?php

namespace App\Modules\Finance\Services;

use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Finance\Models\CommissionRecord;
use App\Modules\Finance\Models\CommissionRule;
use App\Modules\Finance\Support\Money;
use App\Modules\Settings\Services\SettingsService;

/**
 * Commission resolution priority:
 * promotional > astrologer > service > global > settings fallback
 * (commission.default_percent). Within a scope: highest priority, then
 * most recently effective. Percent in basis points, half-up rounding,
 * min/max clamps, commission never exceeds gross.
 */
class CommissionService
{
    private const SCOPE_RANK = ['promotional' => 4, 'astrologer' => 3, 'service' => 2, 'global' => 1];

    public function __construct(private readonly SettingsService $settings) {}

    /**
     * @return array{rule:?CommissionRule, scope:string, percent_bps:?int, commission_paisa:int, net_paisa:int, snapshot:array}
     */
    public function resolve(int $grossPaisa, ?AstrologerProfile $astrologer = null, ?string $service = null): array
    {
        $now = now();
        $rule = CommissionRule::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('effective_from')->orWhere('effective_from', '<=', $now))
            ->where(fn ($q) => $q->whereNull('effective_until')->orWhere('effective_until', '>=', $now))
            ->where(function ($q) use ($astrologer, $service) {
                $q->where('scope', 'global')
                    ->orWhere('scope', 'promotional')
                    ->when($service, fn ($q) => $q->orWhere(fn ($q) => $q->where('scope', 'service')->where('service', $service)))
                    ->when($astrologer, fn ($q) => $q->orWhere(fn ($q) => $q->where('scope', 'astrologer')->where('astrologer_profile_id', $astrologer->id)));
            })
            // Promotional rules may be service/astrologer-scoped too.
            ->get()
            ->filter(function (CommissionRule $r) use ($astrologer, $service) {
                if ($r->astrologer_profile_id !== null && $r->astrologer_profile_id !== $astrologer?->id) {
                    return false;
                }
                if ($r->service !== null && $r->service !== $service) {
                    return false;
                }

                return true;
            })
            ->sortByDesc(fn (CommissionRule $r) => [
                self::SCOPE_RANK[$r->scope] ?? 0,
                $r->priority,
                $r->effective_from?->timestamp ?? 0,
                $r->id,
            ])
            ->first();

        if ($rule === null) {
            $percent = (float) $this->settings->get('commission.default_percent', 20);
            $bps = (int) round($percent * 100);
            $commission = Money::percentBps($grossPaisa, $bps);

            return $this->result(null, 'settings_fallback', $bps, $grossPaisa, $commission);
        }

        $commission = $rule->fixed_paisa !== null
            ? (int) $rule->fixed_paisa
            : Money::percentBps($grossPaisa, (int) $rule->percent_bps);
        if ($rule->min_paisa !== null) {
            $commission = max($commission, (int) $rule->min_paisa);
        }
        if ($rule->max_paisa !== null) {
            $commission = min($commission, (int) $rule->max_paisa);
        }

        return $this->result($rule, $rule->scope, $rule->percent_bps, $grossPaisa, $commission);
    }

    private function result(?CommissionRule $rule, string $scope, ?int $bps, int $gross, int $commission): array
    {
        $commission = max(0, min($commission, $gross));

        return [
            'rule' => $rule,
            'scope' => $scope,
            'percent_bps' => $bps,
            'commission_paisa' => $commission,
            'net_paisa' => $gross - $commission,
            'snapshot' => [
                'scope' => $scope,
                'rule_id' => $rule?->id,
                'rule_name' => $rule?->name,
                'percent_bps' => $bps,
                'fixed_paisa' => $rule?->fixed_paisa,
                'min_paisa' => $rule?->min_paisa,
                'max_paisa' => $rule?->max_paisa,
                'gross_paisa' => $gross,
                'commission_paisa' => $commission,
                'net_paisa' => $gross - $commission,
                'rounding' => 'half_up',
                'resolved_at' => now()->toIso8601String(),
            ],
        ];
    }

    public function record(array $resolved, ?int $earningId, ?int $astrologerProfileId, ?string $service, string $currency, ?int $journalEntryId): CommissionRecord
    {
        return CommissionRecord::create([
            'commission_rule_id' => $resolved['rule']?->id,
            'astrologer_earning_id' => $earningId,
            'astrologer_profile_id' => $astrologerProfileId,
            'service' => $service,
            'gross_paisa' => $resolved['snapshot']['gross_paisa'],
            'percent_bps' => $resolved['percent_bps'],
            'commission_paisa' => $resolved['commission_paisa'],
            'net_paisa' => $resolved['net_paisa'],
            'currency' => $currency,
            'scope_applied' => $resolved['scope'],
            'snapshot' => $resolved['snapshot'],
            'journal_entry_id' => $journalEntryId,
        ]);
    }
}
