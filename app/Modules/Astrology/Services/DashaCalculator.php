<?php

namespace App\Modules\Astrology\Services;

use App\Modules\Astrology\Support\Vedic;
use Carbon\CarbonImmutable;

/**
 * Vimshottari dasha: mahadasha / antardasha / pratyantardasha from the
 * Moon's nakshatra and the fraction already traversed at birth.
 * One dasha year = 365.25 days (documented convention).
 */
class DashaCalculator
{
    private const YEAR_SECONDS = 365.25 * 86400;

    /**
     * @return array<string, mixed>
     */
    public function vimshottari(float $moonSiderealLongitude, CarbonImmutable $birthUtc, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('UTC');
        $nakshatra = Vedic::nakshatraOf($moonSiderealLongitude);
        $startLord = $nakshatra['lord'];
        $startIndex = array_search($startLord, Vedic::DASHA_LORDS, true);
        $elapsedYears = Vedic::DASHA_YEARS[$startLord] * $nakshatra['fraction'];
        $balanceYears = Vedic::DASHA_YEARS[$startLord] - $elapsedYears;

        // Full first mahadasha began before birth; keep its true start so
        // antardasha boundaries are correct, and flag the balance.
        $cursor = $birthUtc->subSeconds((int) round($elapsedYears * self::YEAR_SECONDS));
        $periods = [];
        $current = null;

        for ($i = 0; $i < 10; $i++) {
            $lord = Vedic::DASHA_LORDS[($startIndex + $i) % 9];
            $years = Vedic::DASHA_YEARS[$lord];
            $end = $cursor->addSeconds((int) round($years * self::YEAR_SECONDS));
            $antardashas = $this->subPeriods($lord, $cursor, $years, $now);
            $isCurrent = $now->gte($cursor) && $now->lt($end);

            $period = [
                'lord' => $lord,
                'years' => $years,
                'start' => $cursor->toIso8601String(),
                'end' => $end->toIso8601String(),
                'is_birth_dasha' => $i === 0,
                'balance_years_at_birth' => $i === 0 ? round($balanceYears, 4) : null,
                'current' => $isCurrent,
                'antardashas' => $antardashas,
            ];
            $periods[] = $period;

            if ($isCurrent) {
                $currentAntar = collect($antardashas)->firstWhere('current', true);
                $current = [
                    'lord' => $lord,
                    'start' => $cursor->toIso8601String(),
                    'end' => $end->toIso8601String(),
                    'mahadasha' => $lord,
                    'mahadasha_end' => $end->toIso8601String(),
                    'antardasha' => $currentAntar['lord'] ?? null,
                    'antardasha_end' => $currentAntar['end'] ?? null,
                    'pratyantardasha' => $currentAntar['current_pratyantar']['lord'] ?? null,
                    'pratyantardasha_end' => $currentAntar['current_pratyantar']['end'] ?? null,
                ];
            }
            $cursor = $end;
            if ($cursor->gt($birthUtc->addYears(121))) {
                break;
            }
        }

        return [
            'system' => 'vimshottari',
            'year_days' => 365.25,
            'birth_nakshatra' => $nakshatra['name'],
            'birth_lord' => $startLord,
            'balance_years_at_birth' => round($balanceYears, 4),
            'current' => $current,
            'periods' => $periods,
        ];
    }

    /**
     * Antardashas of one mahadasha, each with its pratyantardashas when it
     * is the currently running antardasha (keeps payloads bounded).
     *
     * @return list<array<string, mixed>>
     */
    private function subPeriods(string $mahaLord, CarbonImmutable $mahaStart, int $mahaYears, CarbonImmutable $now): array
    {
        $startIndex = array_search($mahaLord, Vedic::DASHA_LORDS, true);
        $cursor = $mahaStart;
        $result = [];

        for ($i = 0; $i < 9; $i++) {
            $lord = Vedic::DASHA_LORDS[($startIndex + $i) % 9];
            $years = $mahaYears * Vedic::DASHA_YEARS[$lord] / 120.0;
            $end = $cursor->addSeconds((int) round($years * self::YEAR_SECONDS));
            $isCurrent = $now->gte($cursor) && $now->lt($end);

            $entry = [
                'lord' => $lord,
                'start' => $cursor->toIso8601String(),
                'end' => $end->toIso8601String(),
                'current' => $isCurrent,
            ];
            if ($isCurrent) {
                $entry['pratyantardashas'] = $this->pratyantars($lord, $cursor, $years, $now);
                $entry['current_pratyantar'] = collect($entry['pratyantardashas'])->firstWhere('current', true);
            }
            $result[] = $entry;
            $cursor = $end;
        }

        return $result;
    }

    /** @return list<array<string, mixed>> */
    private function pratyantars(string $antarLord, CarbonImmutable $antarStart, float $antarYears, CarbonImmutable $now): array
    {
        $startIndex = array_search($antarLord, Vedic::DASHA_LORDS, true);
        $cursor = $antarStart;
        $result = [];

        for ($i = 0; $i < 9; $i++) {
            $lord = Vedic::DASHA_LORDS[($startIndex + $i) % 9];
            $years = $antarYears * Vedic::DASHA_YEARS[$lord] / 120.0;
            $end = $cursor->addSeconds((int) round($years * self::YEAR_SECONDS));
            $result[] = [
                'lord' => $lord,
                'start' => $cursor->toIso8601String(),
                'end' => $end->toIso8601String(),
                'current' => $now->gte($cursor) && $now->lt($end),
            ];
            $cursor = $end;
        }

        return $result;
    }
}
