<?php

namespace App\Modules\Astrology\Services;

use App\Modules\Astrology\Astronomy\AstroMath;
use App\Modules\Astrology\Astronomy\Ayanamsa;
use App\Modules\Astrology\Astronomy\Ephemeris;
use App\Modules\Astrology\Support\Vedic;
use Carbon\CarbonImmutable;

/**
 * Panchang (tithi, vara, nakshatra, yoga, karana) + sunrise/sunset,
 * Rahu Kaal, Yamaganda, Gulika, Abhijit and Choghadiya for a date and
 * location, plus a documented muhurat evaluation. Elements are computed
 * at local sunrise (the traditional convention) unless stated.
 */
class PanchangCalculator
{
    public const TITHI_NAMES = [
        'Pratipada', 'Dwitiya', 'Tritiya', 'Chaturthi', 'Panchami', 'Shashthi',
        'Saptami', 'Ashtami', 'Navami', 'Dashami', 'Ekadashi', 'Dwadashi',
        'Trayodashi', 'Chaturdashi',
    ];

    public const YOGA_NAMES = [
        'Vishkumbha', 'Priti', 'Ayushman', 'Saubhagya', 'Shobhana', 'Atiganda',
        'Sukarma', 'Dhriti', 'Shula', 'Ganda', 'Vriddhi', 'Dhruva', 'Vyaghata',
        'Harshana', 'Vajra', 'Siddhi', 'Vyatipata', 'Variyana', 'Parigha', 'Shiva',
        'Siddha', 'Sadhya', 'Shubha', 'Shukla', 'Brahma', 'Indra', 'Vaidhriti',
    ];

    public const KARANA_NAMES = ['Bava', 'Balava', 'Kaulava', 'Taitila', 'Garaja', 'Vanija', 'Vishti'];

    /** Choghadiya quality: good / neutral / bad. */
    public const CHOGHADIYA_QUALITY = [
        'amrit' => 'good', 'shubh' => 'good', 'labh' => 'good',
        'char' => 'neutral', 'udveg' => 'bad', 'rog' => 'bad', 'kaal' => 'bad',
    ];

    private const CHOGHADIYA_CYCLE = ['udveg', 'char', 'labh', 'amrit', 'kaal', 'shubh', 'rog'];

    /**
     * @return array<string, mixed>
     */
    public function panchang(string $date, float $latitude, float $longitude, string $timezone, string $ayanamsa = 'lahiri', ?string $place = null): array
    {
        $local = CarbonImmutable::createFromFormat('Y-m-d', $date, $timezone)->startOfDay();
        $sunTimes = $this->sunTimes($local, $latitude, $longitude, $timezone);

        // Panchang elements at local sunrise (or 06:00 when polar).
        $reference = $sunTimes['sunrise'] ?? $local->addHours(6);
        $jd = AstroMath::julianDay($reference->utc()->timestamp);
        $sunSidereal = Ayanamsa::sidereal($ayanamsa, Ephemeris::sunLongitude($jd), $jd);
        $moonSidereal = Ayanamsa::sidereal($ayanamsa, Ephemeris::moonLongitude($jd), $jd);

        $elongation = AstroMath::norm360($moonSidereal - $sunSidereal);
        $tithiIndex = (int) floor($elongation / 12.0); // 0..29
        $paksha = $tithiIndex < 15 ? 'shukla' : 'krishna';
        $tithiName = match ($tithiIndex) {
            14 => 'Purnima',
            29 => 'Amavasya',
            default => self::TITHI_NAMES[$tithiIndex % 15],
        };

        $yogaIndex = ((int) floor(AstroMath::norm360($sunSidereal + $moonSidereal) / (360.0 / 27))) % 27;
        $karana = $this->karana($elongation);
        $nakshatra = Vedic::nakshatraOf($moonSidereal);
        $weekday = (int) $local->dayOfWeek; // 0=Sunday

        $windows = $this->dayWindows($sunTimes, $weekday, $timezone);
        $choghadiya = $this->choghadiya($sunTimes, $weekday, $timezone);

        return [
            'date' => $date,
            'place' => $place,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'timezone' => $timezone,
            'ayanamsa' => $ayanamsa,
            'vara' => [
                'index' => $weekday,
                'name_key' => 'app.astrology.panchang.vara.'.strtolower($local->format('l')),
            ],
            'tithi' => [
                'index' => $tithiIndex + 1,
                'name' => $tithiName,
                'paksha' => $paksha,
                'paksha_key' => "app.astrology.panchang.paksha.{$paksha}",
            ],
            'nakshatra' => [
                'index' => $nakshatra['index'],
                'name' => $nakshatra['name'],
                'pada' => $nakshatra['pada'],
                'lord' => $nakshatra['lord'],
            ],
            'yoga' => ['index' => $yogaIndex, 'name' => self::YOGA_NAMES[$yogaIndex]],
            'karana' => $karana,
            'sunrise' => $sunTimes['sunrise']?->toIso8601String(),
            'sunset' => $sunTimes['sunset']?->toIso8601String(),
            'solar_noon' => $sunTimes['solar_noon']?->toIso8601String(),
            'rahu_kaal' => $windows['rahu_kaal'],
            'yamaganda' => $windows['yamaganda'],
            'gulika' => $windows['gulika'],
            'abhijit' => $windows['abhijit'],
            'choghadiya' => $choghadiya,
            'auspicious' => $auspicious = $this->auspiciousWindows($windows, $choghadiya, $weekday),
            'auspicious_windows' => $auspicious,
            'sun' => ['longitude' => round($sunSidereal, 4), 'sign' => Vedic::signOf($sunSidereal)],
            'moon' => ['longitude' => round($moonSidereal, 4), 'sign' => Vedic::signOf($moonSidereal)],
            'calculated' => true,
        ];
    }

    /**
     * Documented muhurat scoring for general auspicious activities
     * (not a substitute for event-specific muhurat by an astrologer).
     *
     * @return array<string, mixed>
     */
    public function muhurat(string $date, float $latitude, float $longitude, string $timezone, string $ayanamsa = 'lahiri', ?string $place = null): array
    {
        $panchang = $this->panchang($date, $latitude, $longitude, $timezone, $ayanamsa, $place);
        $factors = [];
        $score = 0;

        $goodTithi = [2, 3, 5, 7, 10, 11, 13]; // within paksha numbering below
        $tithiInPaksha = (($panchang['tithi']['index'] - 1) % 15) + 1;
        $tithiGood = in_array($tithiInPaksha, $goodTithi, true);
        $factors[] = ['key' => 'tithi', 'good' => $tithiGood, 'detail' => $panchang['tithi']['name']];
        $score += $tithiGood ? 25 : 5;

        $goodNakshatra = [0, 3, 4, 6, 7, 11, 12, 13, 14, 16, 20, 21, 22, 25, 26];
        $nakGood = in_array($panchang['nakshatra']['index'], $goodNakshatra, true);
        $factors[] = ['key' => 'nakshatra', 'good' => $nakGood, 'detail' => $panchang['nakshatra']['name']];
        $score += $nakGood ? 25 : 5;

        $varaGood = in_array($panchang['vara']['index'], [1, 3, 4, 5], true); // Mon Wed Thu Fri
        $factors[] = ['key' => 'vara', 'good' => $varaGood, 'detail' => $panchang['vara']['name_key']];
        $score += $varaGood ? 15 : 5;

        $yogaBad = in_array($panchang['yoga']['name'], ['Vyatipata', 'Vaidhriti', 'Parigha', 'Vyaghata'], true);
        $factors[] = ['key' => 'yoga', 'good' => ! $yogaBad, 'detail' => $panchang['yoga']['name']];
        $score += $yogaBad ? 0 : 15;

        $karanaBad = $panchang['karana']['name'] === 'Vishti';
        $factors[] = ['key' => 'karana', 'good' => ! $karanaBad, 'detail' => $panchang['karana']['name']];
        $score += $karanaBad ? 0 : 10;

        $hasGoodWindow = collect($panchang['auspicious'])->isNotEmpty();
        $factors[] = ['key' => 'windows', 'good' => $hasGoodWindow, 'detail' => null];
        $score += $hasGoodWindow ? 10 : 0;

        return [
            'date' => $date,
            'place' => $place,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'timezone' => $timezone,
            'score' => $score,
            'verdict_key' => match (true) {
                $score >= 75 => 'app.astrology.muhurat.verdict.auspicious',
                $score >= 50 => 'app.astrology.muhurat.verdict.mixed',
                default => 'app.astrology.muhurat.verdict.avoid',
            },
            'factors' => $factors,
            'windows' => $panchang['auspicious'],
            'avoid' => array_filter([
                'rahu_kaal' => $panchang['rahu_kaal'],
                'yamaganda' => $panchang['yamaganda'],
                'gulika' => $panchang['gulika'],
            ]),
            'panchang' => $panchang,
            'calculated' => true,
        ];
    }

    /** @return array{name: string, index: int} */
    private function karana(float $elongation): array
    {
        $half = (int) floor($elongation / 6.0); // 0..59
        $name = match (true) {
            $half === 0 => 'Kimstughna',
            $half >= 57 => ['Shakuni', 'Chatushpada', 'Naga'][$half - 57],
            default => self::KARANA_NAMES[($half - 1) % 7],
        };

        return ['name' => $name, 'index' => $half + 1];
    }

    /**
     * @return array{sunrise: ?CarbonImmutable, sunset: ?CarbonImmutable, solar_noon: ?CarbonImmutable}
     */
    private function sunTimes(CarbonImmutable $localDate, float $latitude, float $longitude, string $timezone): array
    {
        // NOAA formula is anchored to a UTC date; evaluate for the UTC date
        // containing local noon so the returned instants fall on the local date.
        $utcAnchor = $localDate->addHours(12)->utc();
        $result = AstroMath::sunriseSunsetUtc(
            (int) $utcAnchor->format('Y'),
            (int) $utcAnchor->format('m'),
            (int) $utcAnchor->format('d'),
            $latitude,
            $longitude,
        );
        if ($result === null) {
            return ['sunrise' => null, 'sunset' => null, 'solar_noon' => null];
        }
        $midnightUtc = $utcAnchor->startOfDay();
        $toLocal = fn (float $minutes) => $midnightUtc->addSeconds((int) round($minutes * 60))->setTimezone($timezone);

        return [
            'sunrise' => $toLocal($result['sunrise_utc_minutes']),
            'sunset' => $toLocal($result['sunset_utc_minutes']),
            'solar_noon' => $toLocal($result['solar_noon_utc_minutes']),
        ];
    }

    /** Eighth-of-daytime windows + Abhijit. */
    private function dayWindows(array $sunTimes, int $weekday, string $timezone): array
    {
        if (! $sunTimes['sunrise'] || ! $sunTimes['sunset']) {
            return ['rahu_kaal' => null, 'yamaganda' => null, 'gulika' => null, 'abhijit' => null];
        }
        $start = $sunTimes['sunrise']->timestamp;
        $segment = ($sunTimes['sunset']->timestamp - $start) / 8;
        // 1-indexed segment by weekday (0=Sunday).
        $segments = [
            'rahu_kaal' => [8, 2, 7, 5, 6, 4, 3],
            'yamaganda' => [5, 4, 3, 2, 1, 7, 6],
            'gulika' => [7, 6, 5, 4, 3, 2, 1],
        ];
        $window = function (int $seg) use ($start, $segment, $timezone) {
            $from = CarbonImmutable::createFromTimestamp((int) round($start + ($seg - 1) * $segment), $timezone);
            $to = CarbonImmutable::createFromTimestamp((int) round($start + $seg * $segment), $timezone);

            return ['start' => $from->toIso8601String(), 'end' => $to->toIso8601String()];
        };

        $noon = $sunTimes['solar_noon']->timestamp;
        $halfAbhijit = ($sunTimes['sunset']->timestamp - $start) / 30; // 1/15 of day, half each side

        return [
            'rahu_kaal' => $window($segments['rahu_kaal'][$weekday]),
            'yamaganda' => $window($segments['yamaganda'][$weekday]),
            'gulika' => $window($segments['gulika'][$weekday]),
            'abhijit' => [
                'start' => CarbonImmutable::createFromTimestamp((int) round($noon - $halfAbhijit), $timezone)->toIso8601String(),
                'end' => CarbonImmutable::createFromTimestamp((int) round($noon + $halfAbhijit), $timezone)->toIso8601String(),
                // Wednesday Abhijit is traditionally avoided.
                'avoid' => $weekday === 3,
            ],
        ];
    }

    private function choghadiya(array $sunTimes, int $weekday, string $timezone): array
    {
        if (! $sunTimes['sunrise'] || ! $sunTimes['sunset']) {
            return ['day' => [], 'night' => []];
        }
        $dayStartNames = ['udveg', 'amrit', 'rog', 'labh', 'shubh', 'char', 'kaal'];   // Sun..Sat
        $nightStartNames = ['shubh', 'char', 'kaal', 'udveg', 'amrit', 'rog', 'labh'];

        $build = function (CarbonImmutable $from, CarbonImmutable $to, string $first) use ($timezone) {
            $segment = ($to->timestamp - $from->timestamp) / 8;
            $startIndex = array_search($first, self::CHOGHADIYA_CYCLE, true);
            $rows = [];
            for ($i = 0; $i < 8; $i++) {
                $name = self::CHOGHADIYA_CYCLE[($startIndex + $i) % 7];
                $rows[] = [
                    'name' => $name,
                    'name_key' => "app.astrology.panchang.choghadiya.{$name}",
                    'quality' => self::CHOGHADIYA_QUALITY[$name],
                    'start' => CarbonImmutable::createFromTimestamp((int) round($from->timestamp + $i * $segment), $timezone)->toIso8601String(),
                    'end' => CarbonImmutable::createFromTimestamp((int) round($from->timestamp + ($i + 1) * $segment), $timezone)->toIso8601String(),
                ];
            }

            return $rows;
        };

        $nextSunrise = $sunTimes['sunrise']->addDay();

        return [
            'day' => $build($sunTimes['sunrise'], $sunTimes['sunset'], $dayStartNames[$weekday]),
            'night' => $build($sunTimes['sunset'], $nextSunrise, $nightStartNames[$weekday]),
        ];
    }

    private function auspiciousWindows(array $windows, array $choghadiya, int $weekday): array
    {
        $result = [];
        if ($windows['abhijit'] && ! $windows['abhijit']['avoid']) {
            $result[] = [
                'key' => 'abhijit',
                'name_key' => 'app.astrology.panchang.abhijit',
                'start' => $windows['abhijit']['start'],
                'end' => $windows['abhijit']['end'],
            ];
        }
        foreach ($choghadiya['day'] as $row) {
            if ($row['quality'] === 'good') {
                $result[] = [
                    'key' => 'choghadiya_'.$row['name'],
                    'name_key' => $row['name_key'],
                    'start' => $row['start'],
                    'end' => $row['end'],
                ];
            }
        }

        return $result;
    }
}
