<?php

namespace App\Modules\Astrology\Providers;

use App\Modules\Astrology\Astronomy\Ayanamsa;
use App\Modules\Astrology\Contracts\AstrologyProviderInterface;
use App\Modules\Astrology\Models\HoroscopeContent;
use App\Modules\Astrology\Services\AshtakootaMatcher;
use App\Modules\Astrology\Services\ChartCalculator;
use App\Modules\Astrology\Services\DashaCalculator;
use App\Modules\Astrology\Services\PanchangCalculator;
use App\Modules\Astrology\Services\YogaDoshaAnalyzer;
use App\Modules\Astrology\Support\BirthInput;
use App\Modules\Astrology\Support\Vedic;
use Carbon\CarbonImmutable;

/**
 * Default provider: the built-in PHP astronomical engine.
 *
 * Real calculations (Meeus series + JPL Keplerian elements), sidereal
 * zodiac with configurable ayanamsa (Lahiri default), whole-sign houses.
 * Arcminute-class accuracy — documented in every report's methodology.
 * See docs/astrology/provider-evaluation.md for why this is the default
 * and which external API to buy when enrichment is wanted.
 */
class BuiltinAstrologyProvider implements AstrologyProviderInterface
{
    public function __construct(
        private readonly ChartCalculator $charts,
        private readonly DashaCalculator $dasha,
        private readonly YogaDoshaAnalyzer $yogaDosha,
        private readonly AshtakootaMatcher $matcher,
        private readonly PanchangCalculator $panchang,
    ) {}

    public function key(): string
    {
        return 'builtin';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function generateKundli(BirthInput $input, string $ayanamsa = 'lahiri'): array
    {
        $ascendant = $this->getAscendant($input, $ayanamsa);
        $planets = $this->charts->planetPositions($input, $ayanamsa, $ascendant['sign']);
        $moon = collect($planets)->firstWhere('key', 'moon');
        $jd = $this->charts->julianDay($input);

        return [
            'provider' => $this->key(),
            'ayanamsa' => $ayanamsa,
            'ayanamsa_degrees' => round(Ayanamsa::degrees($ayanamsa, $jd), 6),
            'birth' => $input->toArray(),
            'ascendant' => $ascendant,
            'planets' => $planets,
            'houses' => $this->charts->houses($ascendant['sign'], $planets),
            'charts' => $this->charts->divisionalCharts($input, $ayanamsa, $planets, $ascendant),
            'nakshatra' => $this->nakshatraDetails($moon),
            'dasha' => $this->dasha->vimshottari((float) $moon['longitude'], $input->utcInstant()),
            'yogas' => $this->yogaDosha->yogas($planets, $ascendant['sign']),
            'doshas' => $this->yogaDosha->doshas($planets, $ascendant['sign'], $ayanamsa),
            'interpretation' => $this->interpretation($ascendant, $moon, $planets),
            'methodology' => [
                'provider' => $this->key(),
                'ayanamsa' => $ayanamsa,
                'zodiac' => 'sidereal',
                'house_system' => 'whole_sign',
                'accuracy_key' => 'app.astrology.methodology.accuracy_builtin',
                'unknown_time_convention' => $input->timeUnknown ? 'local_noon' : null,
            ],
            'calculated' => true,
        ];
    }

    public function getPlanetPositions(BirthInput $input, string $ayanamsa = 'lahiri'): array
    {
        return $this->charts->planetPositions($input, $ayanamsa, $this->getAscendant($input, $ayanamsa)['sign']);
    }

    public function getAscendant(BirthInput $input, string $ayanamsa = 'lahiri'): array
    {
        return $this->charts->ascendant($input, $ayanamsa);
    }

    public function getDivisionalCharts(BirthInput $input, string $ayanamsa = 'lahiri'): array
    {
        $ascendant = $this->getAscendant($input, $ayanamsa);
        $planets = $this->charts->planetPositions($input, $ayanamsa, $ascendant['sign']);

        return $this->charts->divisionalCharts($input, $ayanamsa, $planets, $ascendant);
    }

    public function getDasha(BirthInput $input, string $ayanamsa = 'lahiri'): array
    {
        $moon = collect($this->getPlanetPositions($input, $ayanamsa))->firstWhere('key', 'moon');

        return $this->dasha->vimshottari((float) $moon['longitude'], $input->utcInstant());
    }

    public function getNakshatra(BirthInput $input, string $ayanamsa = 'lahiri'): array
    {
        $moon = collect($this->getPlanetPositions($input, $ayanamsa))->firstWhere('key', 'moon');

        return $this->nakshatraDetails($moon);
    }

    public function getYogas(BirthInput $input, string $ayanamsa = 'lahiri'): array
    {
        $ascendant = $this->getAscendant($input, $ayanamsa);

        return $this->yogaDosha->yogas($this->getPlanetPositions($input, $ayanamsa), $ascendant['sign']);
    }

    public function getDoshas(BirthInput $input, string $ayanamsa = 'lahiri'): array
    {
        $ascendant = $this->getAscendant($input, $ayanamsa);

        return $this->yogaDosha->doshas($this->getPlanetPositions($input, $ayanamsa), $ascendant['sign'], $ayanamsa);
    }

    public function getMatchmaking(BirthInput $a, BirthInput $b, string $ayanamsa = 'lahiri'): array
    {
        $moonOf = function (BirthInput $input) use ($ayanamsa) {
            $planets = $this->getPlanetPositions($input, $ayanamsa);
            $moon = collect($planets)->firstWhere('key', 'moon');
            $ascendant = $this->getAscendant($input, $ayanamsa);

            return [$moon, $planets, $ascendant];
        };
        [$moonA, $planetsA, $ascA] = $moonOf($a);
        [$moonB, $planetsB, $ascB] = $moonOf($b);

        $match = $this->matcher->match(
            ['sign' => $moonA['sign'], 'nakshatra_index' => $moonA['nakshatra_index']],
            ['sign' => $moonB['sign'], 'nakshatra_index' => $moonB['nakshatra_index']],
        );

        $mangalOf = function (array $planets, int $ascSign) use ($ayanamsa) {
            $doshas = $this->yogaDosha->doshas($planets, $ascSign, $ayanamsa);

            return collect($doshas)->firstWhere('key', 'mangal');
        };
        $mangalA = $mangalOf($planetsA, $ascA['sign']);
        $mangalB = $mangalOf($planetsB, $ascB['sign']);
        $mangalCompatible = ($mangalA['present'] ?? false) === ($mangalB['present'] ?? false)
            || ! ($mangalA['present'] ?? false) && ! ($mangalB['present'] ?? false);

        return [
            'provider' => $this->key(),
            'ayanamsa' => $ayanamsa,
            'partners' => [
                ['birth' => $a->toArray(), 'moon_sign' => $moonA['sign'], 'moon_sign_key' => $moonA['sign_key'], 'nakshatra' => $moonA['nakshatra'], 'pada' => $moonA['pada']],
                ['birth' => $b->toArray(), 'moon_sign' => $moonB['sign'], 'moon_sign_key' => $moonB['sign_key'], 'nakshatra' => $moonB['nakshatra'], 'pada' => $moonB['pada']],
            ],
            'total' => $match['total'],
            'total_score' => $match['total'],
            'max' => $match['max'],
            'categories' => $match['categories'],
            'verdict_key' => $match['verdict_key'],
            'summary_key' => $match['verdict_key'],
            'mangal' => [
                'a' => $mangalA,
                'b' => $mangalB,
                'compatible' => $mangalCompatible,
                'summary_key' => $mangalCompatible
                    ? 'app.astrology.matchmaking.mangal_compatible'
                    : 'app.astrology.matchmaking.mangal_mismatch',
            ],
            'warnings' => array_values(array_unique([...$a->warnings(), ...$b->warnings()])),
            'methodology' => [
                'provider' => $this->key(),
                'ayanamsa' => $ayanamsa,
                'system' => 'ashtakoota',
                'accuracy_key' => 'app.astrology.methodology.accuracy_builtin',
            ],
            'calculated' => true,
        ];
    }

    public function getPanchang(string $date, float $latitude, float $longitude, string $timezone, string $ayanamsa = 'lahiri', ?string $place = null): array
    {
        return $this->panchang->panchang($date, $latitude, $longitude, $timezone, $ayanamsa, $place)
            + ['provider' => $this->key()];
    }

    public function getMuhurat(string $date, float $latitude, float $longitude, string $timezone, string $ayanamsa = 'lahiri', ?string $place = null): array
    {
        return $this->panchang->muhurat($date, $latitude, $longitude, $timezone, $ayanamsa, $place)
            + ['provider' => $this->key()];
    }

    public function getHoroscope(string $sign, string $period, string $locale): ?array
    {
        // Editorial content only — published by admins, never calculated
        // or fabricated. Null = honest empty state.
        $today = CarbonImmutable::now()->toDateString();
        $content = HoroscopeContent::query()
            ->where('sign', $sign)
            ->where('period', $period)
            ->where('locale', $locale)
            ->where('is_published', true)
            ->whereDate('starts_on', '<=', $today)
            ->whereDate('ends_on', '>=', $today)
            ->latest('starts_on')
            ->first();

        return $content?->toPublicArray();
    }

    /** @param array<string, mixed> $moon */
    private function nakshatraDetails(array $moon): array
    {
        return [
            'name' => $moon['nakshatra'],
            'index' => $moon['nakshatra_index'],
            'pada' => $moon['pada'],
            'lord' => $moon['nakshatra_lord'],
            'moon_sign' => $moon['sign'],
            'moon_sign_key' => $moon['sign_key'],
            'gana' => Vedic::NAKSHATRA_GANA[$moon['nakshatra_index']],
            'nadi' => Vedic::NAKSHATRA_NADI[$moon['nakshatra_index']],
            'yoni' => Vedic::NAKSHATRA_YONI[$moon['nakshatra_index']][0],
        ];
    }

    /**
     * Structured interpretation items (translation keys + params) derived
     * from the calculated chart — rendered in en/ne/hi by the UI/PDF.
     *
     * @param  list<array<string, mixed>>  $planets
     * @return list<array<string, mixed>>
     */
    private function interpretation(array $ascendant, array $moon, array $planets): array
    {
        $sun = collect($planets)->firstWhere('key', 'sun');

        return [
            [
                'title_key' => 'app.astrology.interpretation.lagna_title',
                'body_key' => 'app.astrology.interpretation.lagna_body',
                'params' => ['sign' => $ascendant['sign_key'], 'lord' => $ascendant['lord']],
            ],
            [
                'title_key' => 'app.astrology.interpretation.moon_title',
                'body_key' => 'app.astrology.interpretation.moon_body',
                'params' => ['sign' => $moon['sign_key'], 'nakshatra' => $moon['nakshatra'], 'pada' => $moon['pada']],
            ],
            [
                'title_key' => 'app.astrology.interpretation.sun_title',
                'body_key' => 'app.astrology.interpretation.sun_body',
                'params' => ['sign' => $sun['sign_key'], 'house' => $sun['house']],
            ],
        ];
    }
}
