<?php

namespace App\Modules\Astrology\Services;

use App\Modules\Astrology\Astronomy\AstroMath;
use App\Modules\Astrology\Astronomy\Ayanamsa;
use App\Modules\Astrology\Astronomy\Ephemeris;
use App\Modules\Astrology\Support\BirthInput;
use App\Modules\Astrology\Support\Vedic;

/**
 * Sidereal chart calculation from the built-in ephemeris: graha positions,
 * lagna, whole-sign houses and divisional (varga) charts.
 */
class ChartCalculator
{
    public const DIVISIONAL = ['D1', 'D2', 'D3', 'D7', 'D9', 'D10', 'D12', 'D16', 'D20', 'D24', 'D27', 'D30', 'D40', 'D45', 'D60'];

    public function julianDay(BirthInput $input): float
    {
        return AstroMath::julianDay($input->utcInstant()->timestamp);
    }

    /**
     * Sidereal positions of the nine grahas.
     *
     * @return list<array<string, mixed>>
     */
    public function planetPositions(BirthInput $input, string $ayanamsa, ?int $ascendantSign = null): array
    {
        $jd = $this->julianDay($input);
        $positions = [];
        foreach (Vedic::GRAHAS as $graha) {
            $tropical = Ephemeris::longitude($graha, $jd);
            $sidereal = Ayanamsa::sidereal($ayanamsa, $tropical, $jd);
            $sign = Vedic::signOf($sidereal);
            $nakshatra = Vedic::nakshatraOf($sidereal);
            $positions[] = [
                'key' => $graha,
                'abbr' => Vedic::GRAHA_ABBR[$graha],
                'longitude' => round($sidereal, 6),
                'tropical_longitude' => round($tropical, 6),
                'sign' => $sign,
                'sign_key' => Vedic::SIGNS[$sign],
                'degree_in_sign' => round(Vedic::degreeInSign($sidereal), 4),
                'house' => $ascendantSign !== null ? Vedic::houseOf($sign, $ascendantSign) : null,
                'nakshatra' => $nakshatra['name'],
                'nakshatra_index' => $nakshatra['index'],
                'nakshatra_lord' => $nakshatra['lord'],
                'pada' => $nakshatra['pada'],
                'retrograde' => Ephemeris::isRetrograde($graha, $jd),
                'dignity' => Vedic::dignity($graha, $sign),
            ];
        }

        return $positions;
    }

    /** @return array<string, mixed> */
    public function ascendant(BirthInput $input, string $ayanamsa): array
    {
        $jd = $this->julianDay($input);
        $tropical = AstroMath::ascendant($jd, $input->latitude, $input->longitude);
        $sidereal = Ayanamsa::sidereal($ayanamsa, $tropical, $jd);
        $sign = Vedic::signOf($sidereal);
        $nakshatra = Vedic::nakshatraOf($sidereal);

        return [
            'longitude' => round($sidereal, 6),
            'sign' => $sign,
            'sign_key' => Vedic::SIGNS[$sign],
            'degree_in_sign' => round(Vedic::degreeInSign($sidereal), 4),
            'lord' => Vedic::SIGN_LORDS[$sign],
            'nakshatra' => $nakshatra['name'],
            'pada' => $nakshatra['pada'],
            'reliable' => ! $input->timeUnknown,
        ];
    }

    /**
     * Whole-sign houses with occupants.
     *
     * @param  list<array<string, mixed>>  $planets
     * @return list<array<string, mixed>>
     */
    public function houses(int $ascendantSign, array $planets): array
    {
        $houses = [];
        for ($house = 1; $house <= 12; $house++) {
            $sign = ($ascendantSign + $house - 1) % 12;
            $houses[] = [
                'house' => $house,
                'sign' => $sign,
                'sign_key' => Vedic::SIGNS[$sign],
                'lord' => Vedic::SIGN_LORDS[$sign],
                'planets' => array_values(array_map(
                    fn (array $p) => $p['key'],
                    array_filter($planets, fn (array $p) => $p['sign'] === $sign),
                )),
            ];
        }

        return $houses;
    }

    /**
     * Sign occupied in a divisional chart for a sidereal longitude,
     * using the standard classical rules (see docs/PHASE_5.md).
     */
    public function divisionalSign(string $chart, float $siderealLongitude): int
    {
        $sign = Vedic::signOf($siderealLongitude);
        $deg = Vedic::degreeInSign($siderealLongitude);
        $odd = $sign % 2 === 0; // Aries (0) is the 1st/odd sign
        $quality = Vedic::SIGN_QUALITY[$sign];
        $element = Vedic::SIGN_ELEMENT[$sign];

        $varga = fn (int $parts, int $start) => ($start + min($parts - 1, (int) floor($deg / (30.0 / $parts)))) % 12;

        return match ($chart) {
            'D1' => $sign,
            // Hora: odd sign first half Leo, second Cancer; even reversed.
            'D2' => $odd ? ($deg < 15 ? 4 : 3) : ($deg < 15 ? 3 : 4),
            // Drekkana: same, 5th, 9th.
            'D3' => ($sign + [0, 4, 8][min(2, (int) floor($deg / 10))]) % 12,
            // Saptamsa: odd from same sign, even from 7th.
            'D7' => $varga(7, $odd ? $sign : ($sign + 6) % 12),
            // Navamsa: movable same, fixed 9th, dual 5th.
            'D9' => $varga(9, ($sign + match ($quality) {
                'movable' => 0, 'fixed' => 8, default => 4,
            }) % 12),
            // Dasamsa: odd from same, even from 9th.
            'D10' => $varga(10, $odd ? $sign : ($sign + 8) % 12),
            // Dwadasamsa: from same sign.
            'D12' => $varga(12, $sign),
            // Shodasamsa: movable Aries, fixed Leo, dual Sagittarius.
            'D16' => $varga(16, match ($quality) {
                'movable' => 0, 'fixed' => 4, default => 8,
            }),
            // Vimsamsa: movable Aries, fixed Sagittarius, dual Leo.
            'D20' => $varga(20, match ($quality) {
                'movable' => 0, 'fixed' => 8, default => 4,
            }),
            // Chaturvimsamsa: odd Leo, even Cancer.
            'D24' => $varga(24, $odd ? 4 : 3),
            // Bhamsa: fire Aries, earth Cancer, air Libra, water Capricorn.
            'D27' => $varga(27, match ($element) {
                'fire' => 0, 'earth' => 3, 'air' => 6, default => 9,
            }),
            'D30' => $this->trimsamsaSign($sign, $deg, $odd),
            // Khavedamsa: odd Aries, even Libra.
            'D40' => $varga(40, $odd ? 0 : 6),
            // Akshavedamsa: movable Aries, fixed Leo, dual Sagittarius.
            'D45' => $varga(45, match ($quality) {
                'movable' => 0, 'fixed' => 4, default => 8,
            }),
            // Shastiamsa: sequential from same sign (deity ignored).
            'D60' => $varga(60, $sign),
            default => $sign,
        };
    }

    private function trimsamsaSign(int $sign, float $deg, bool $odd): int
    {
        // Unequal Trimsamsa divisions ruled by Mars/Saturn/Jupiter/Mercury/Venus.
        $table = $odd
            ? [[5, 0], [10, 10], [18, 8], [25, 2], [30, 6]]     // Ar Aq Sg Ge Li
            : [[5, 1], [12, 5], [20, 11], [25, 9], [30, 7]];   // Ta Vi Pi Cp Sc
        foreach ($table as [$limit, $result]) {
            if ($deg < $limit) {
                return $result;
            }
        }

        return $table[4][1];
    }

    /**
     * All divisional charts: ascendant sign + houses with planet markers,
     * in the shape the SVG chart components render.
     *
     * @param  list<array<string, mixed>>  $planets
     * @return array<string, array<string, mixed>>
     */
    public function divisionalCharts(BirthInput $input, string $ayanamsa, array $planets, array $ascendant): array
    {
        $charts = [];
        foreach (self::DIVISIONAL as $chart) {
            $ascSign = $this->divisionalSign($chart, (float) $ascendant['longitude']);
            $houses = [];
            for ($house = 1; $house <= 12; $house++) {
                $sign = ($ascSign + $house - 1) % 12;
                $occupants = [];
                foreach ($planets as $planet) {
                    if ($this->divisionalSign($chart, (float) $planet['longitude']) === $sign) {
                        $occupants[] = [
                            'key' => $planet['key'],
                            'abbr' => $planet['abbr'],
                            'retrograde' => $planet['retrograde'],
                        ];
                    }
                }
                $houses[] = ['house' => $house, 'sign' => $sign, 'planets' => $occupants];
            }
            $charts[$chart] = ['ascendant_sign' => $ascSign, 'houses' => $houses];
        }

        return $charts;
    }
}
