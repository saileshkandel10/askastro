<?php

namespace App\Modules\Astrologers\Services;

use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Astrologers\Models\PricingRule;
use App\Modules\Astrologers\Models\PricingSnapshot;
use App\Modules\Settings\Services\SettingsService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Server-side pricing resolution. The frontend never sets a price.
 *
 * Priority (highest first), all rates integer paisa per minute:
 *   1. promotional rule in its effective window (service-specific promo
 *      beats any-service promo; then higher priority, then newest)
 *   2. astrologer-specific: admin pricing_rules scope=astrologer, else the
 *      astrologer's own astrologer_pricing row
 *   3. country-specific rule (viewer's country)
 *   4. service-specific rule
 *   5. global default rule
 *   6. settings fallback (pricing.default_{service}_paisa)
 * Within a scope: service-specific beats any-service, then higher
 * `priority`, then most recently updated.
 */
class PricingEngine
{
    /**
     * Phase 11: per-request memo of active pricing rules (this service
     * is container-scoped). Marketplace cards resolve 3 services per
     * astrologer; without this each card issued 2 queries per service
     * (72+ for a 12-card page). Keyed by service+currency+minute so
     * effective-window boundaries still apply; cleared whenever a
     * PricingRule model is saved/deleted (AppServiceProvider).
     *
     * @var array<string, \Illuminate\Database\Eloquent\Collection>
     */
    private array $rulesMemo = [];

    public function clearRulesMemo(): void
    {
        $this->rulesMemo = [];
    }

    public function __construct(private readonly SettingsService $settings) {}

    /**
     * @return array{rate_paisa: int, currency: string, scope: string, provenance: array<string, mixed>}
     */
    public function resolve(AstrologerProfile $profile, string $service, ?int $countryId = null, string $currency = 'NPR', ?CarbonInterface $at = null): array
    {
        $at ??= now();
        $memoKey = $service.'|'.$currency.'|'.$at->format('YmdHi');
        $rules = $this->rulesMemo[$memoKey] ??= PricingRule::query()
            ->where('is_active', true)
            ->where('currency', $currency)
            ->where(fn ($q) => $q->whereNull('service')->orWhere('service', $service))
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $at))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $at))
            ->get();

        $pick = function (string $scope, callable $filter) use ($rules, $service) {
            return $rules->where('scope', $scope)->filter($filter)
                ->sortByDesc(fn (PricingRule $r) => [
                    $r->service === $service ? 1 : 0,
                    $r->priority,
                    $r->updated_at?->timestamp ?? 0,
                ])->first();
        };

        $candidates = [
            'promotional' => $pick('promotional', fn (PricingRule $r) => $r->astrologer_profile_id === null || $r->astrologer_profile_id === $profile->id),
            'astrologer' => $pick('astrologer', fn (PricingRule $r) => $r->astrologer_profile_id === $profile->id),
            'country' => $countryId ? $pick('country', fn (PricingRule $r) => $r->country_id === $countryId) : null,
            'service' => $pick('service', fn (PricingRule $r) => $r->service === $service),
            'global' => $pick('global', fn () => true),
        ];

        // Astrologer's own rate sits inside the astrologer tier, below an
        // admin astrologer-specific rule but above country/service/global.
        // Use the eager-loaded relation on listing pages (no query).
        $own = $profile->relationLoaded('pricing')
            ? $profile->pricing->first(fn ($row) => $row->service === $service
                && $row->currency === $currency && $row->is_active)
            : $profile->pricing()
                ->where('service', $service)->where('currency', $currency)->where('is_active', true)
                ->first();

        if ($candidates['promotional']) {
            return $this->result($candidates['promotional'], $currency);
        }
        if ($candidates['astrologer']) {
            return $this->result($candidates['astrologer'], $currency);
        }
        if ($own) {
            return [
                'rate_paisa' => (int) $own->rate_paisa,
                'currency' => $currency,
                'scope' => 'astrologer',
                'provenance' => ['source' => 'astrologer_pricing', 'astrologer_pricing_id' => $own->id, 'service' => $service],
            ];
        }
        foreach (['country', 'service', 'global'] as $scope) {
            if ($candidates[$scope]) {
                return $this->result($candidates[$scope], $currency);
            }
        }

        $fallback = (int) $this->settings->get("pricing.default_{$service}_paisa", 2000);

        return [
            'rate_paisa' => $fallback,
            'currency' => $currency,
            'scope' => 'global',
            'provenance' => ['source' => 'settings', 'key' => "pricing.default_{$service}_paisa", 'service' => $service],
        ];
    }

    /** @return array{rate_paisa: int, currency: string, scope: string, provenance: array<string, mixed>} */
    private function result(PricingRule $rule, string $currency): array
    {
        return [
            'rate_paisa' => (int) $rule->rate_paisa,
            'currency' => $currency,
            'scope' => $rule->scope,
            'provenance' => [
                'source' => 'pricing_rule', 'pricing_rule_id' => $rule->id,
                'scope' => $rule->scope, 'service' => $rule->service,
                'country_id' => $rule->country_id, 'priority' => $rule->priority,
                'name' => $rule->name,
            ],
        ];
    }

    /** Immutable snapshot taken when a booking/reservation is confirmed. */
    public function snapshot(AstrologerProfile $profile, string $service, ?int $countryId = null, string $currency = 'NPR', ?Model $subject = null): PricingSnapshot
    {
        $resolved = $this->resolve($profile, $service, $countryId, $currency);

        return PricingSnapshot::create([
            'astrologer_profile_id' => $profile->id,
            'service' => $service,
            'rate_paisa' => $resolved['rate_paisa'],
            'currency' => $resolved['currency'],
            'commission_percent' => (float) $this->settings->get('commission.default_percent', 20),
            'resolved_scope' => $resolved['scope'],
            'provenance' => $resolved['provenance'],
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
        ]);
    }

    /** Enforce admin min/max bounds on astrologer-set rates. */
    public function assertRateWithinBounds(int $ratePaisa): void
    {
        $min = (int) $this->settings->get('pricing.min_rate_paisa', 100);
        $max = (int) $this->settings->get('pricing.max_rate_paisa', 100000);
        if ($ratePaisa < $min || $ratePaisa > $max) {
            throw ValidationException::withMessages([
                'rate_paisa' => __('app.astrologer.rate_out_of_bounds', [
                    'min' => number_format($min / 100, 2), 'max' => number_format($max / 100, 2),
                ]),
            ]);
        }
    }
}
