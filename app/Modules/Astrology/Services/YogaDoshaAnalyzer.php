<?php

namespace App\Modules\Astrology\Services;

use App\Modules\Astrology\Astronomy\AstroMath;
use App\Modules\Astrology\Astronomy\Ayanamsa;
use App\Modules\Astrology\Astronomy\Ephemeris;
use App\Modules\Astrology\Support\Vedic;
use Carbon\CarbonImmutable;

/**
 * Rule-based yoga/dosha detection from a calculated chart. Rules are the
 * standard textbook ones documented in docs/PHASE_5.md; every result
 * carries translation keys, never hardcoded prose.
 */
class YogaDoshaAnalyzer
{
    /**
     * @param  list<array<string, mixed>>  $planets
     * @return list<array<string, mixed>>
     */
    public function yogas(array $planets, int $ascendantSign): array
    {
        $byKey = collect($planets)->keyBy('key');
        $houseFrom = fn (string $graha, int $fromSign) => Vedic::houseOf($byKey[$graha]['sign'], $fromSign);
        $kendra = [1, 4, 7, 10];
        $yogas = [];

        $add = function (string $key, bool $present) use (&$yogas) {
            $yogas[] = [
                'key' => $key,
                'present' => $present,
                'name_key' => "app.astrology.yogas.{$key}.name",
                'description_key' => "app.astrology.yogas.{$key}.description",
            ];
        };

        // Gaja Kesari: Jupiter in a kendra from the Moon.
        $add('gaja_kesari', in_array($houseFrom('jupiter', $byKey['moon']['sign']), $kendra, true));
        // Budha-Aditya: Sun and Mercury in the same sign.
        $add('budha_aditya', $byKey['sun']['sign'] === $byKey['mercury']['sign']);
        // Chandra-Mangala: Moon and Mars in the same sign.
        $add('chandra_mangala', $byKey['moon']['sign'] === $byKey['mars']['sign']);

        // Pancha Mahapurusha: Mars/Mercury/Jupiter/Venus/Saturn in own or
        // exaltation sign in a kendra from lagna.
        $mahapurusha = [
            'mars' => 'ruchaka', 'mercury' => 'bhadra', 'jupiter' => 'hamsa',
            'venus' => 'malavya', 'saturn' => 'sasa',
        ];
        foreach ($mahapurusha as $graha => $key) {
            $add($key, in_array($byKey[$graha]['dignity'], ['own', 'exalted'], true)
                && in_array($houseFrom($graha, $ascendantSign), $kendra, true));
        }

        // Kemadruma: no graha (except Sun/Rahu/Ketu) in 2nd/12th from or
        // conjunct the Moon, and no cancellation by a graha in kendra
        // from Moon or lagna.
        $others = ['mars', 'mercury', 'jupiter', 'venus', 'saturn'];
        $flanking = collect($others)->contains(
            fn (string $g) => in_array($houseFrom($g, $byKey['moon']['sign']), [1, 2, 12], true)
        );
        $cancelled = collect($others)->contains(
            fn (string $g) => in_array($houseFrom($g, $byKey['moon']['sign']), $kendra, true)
                || in_array($houseFrom($g, $ascendantSign), $kendra, true)
        );
        $add('kemadruma', ! $flanking && ! $cancelled);

        // Raja yoga (simple form): a kendra lord conjunct a trikona lord.
        $lordOf = fn (int $house) => Vedic::SIGN_LORDS[($ascendantSign + $house - 1) % 12];
        $kendraLords = array_unique(array_map($lordOf, [1, 4, 7, 10]));
        $trikonaLords = array_unique(array_map($lordOf, [1, 5, 9]));
        $raja = false;
        foreach ($kendraLords as $k) {
            foreach ($trikonaLords as $t) {
                if ($k !== $t && isset($byKey[$k], $byKey[$t]) && $byKey[$k]['sign'] === $byKey[$t]['sign']) {
                    $raja = true;
                }
            }
        }
        $add('raja', $raja);

        // Dhana yoga (simple form): 2nd and 11th lords conjunct.
        $l2 = $lordOf(2);
        $l11 = $lordOf(11);
        $add('dhana', $l2 !== $l11 && isset($byKey[$l2], $byKey[$l11])
            && $byKey[$l2]['sign'] === $byKey[$l11]['sign']);

        return $yogas;
    }

    /**
     * @param  list<array<string, mixed>>  $planets
     * @return list<array<string, mixed>>
     */
    public function doshas(array $planets, int $ascendantSign, string $ayanamsa, ?CarbonImmutable $now = null): array
    {
        $byKey = collect($planets)->keyBy('key');
        $now ??= CarbonImmutable::now('UTC');
        $doshas = [];

        // Mangal (Kuja) dosha: Mars in 1/2/4/7/8/12 from lagna, Moon, Venus.
        $mangalHouses = [1, 2, 4, 7, 8, 12];
        $from = [];
        foreach (['lagna' => $ascendantSign, 'moon' => $byKey['moon']['sign'], 'venus' => $byKey['venus']['sign']] as $ref => $sign) {
            $house = Vedic::houseOf($byKey['mars']['sign'], $sign);
            $from[$ref] = ['house' => $house, 'present' => in_array($house, $mangalHouses, true)];
        }
        $mangalCount = collect($from)->where('present', true)->count();
        $cancelled = in_array($byKey['mars']['dignity'], ['own', 'exalted'], true);
        $doshas[] = [
            'key' => 'mangal',
            'present' => $mangalCount > 0 && ! $cancelled,
            'severity' => $cancelled || $mangalCount === 0 ? 'none' : ($mangalCount >= 3 ? 'high' : ($mangalCount === 2 ? 'medium' : 'low')),
            'cancelled' => $cancelled && $mangalCount > 0,
            'from' => $from,
            'name_key' => 'app.astrology.doshas.mangal.name',
            'description_key' => 'app.astrology.doshas.mangal.description',
        ];

        // Kaal Sarp: all seven grahas on one side of the Rahu–Ketu axis.
        $rahu = (float) $byKey['rahu']['longitude'];
        $sides = collect(['sun', 'moon', 'mars', 'mercury', 'jupiter', 'venus', 'saturn'])
            ->map(fn (string $g) => AstroMath::norm360((float) $byKey[$g]['longitude'] - $rahu) < 180.0)
            ->unique();
        $doshas[] = [
            'key' => 'kaal_sarp',
            'present' => $sides->count() === 1,
            'severity' => $sides->count() === 1 ? 'medium' : 'none',
            'name_key' => 'app.astrology.doshas.kaal_sarp.name',
            'description_key' => 'app.astrology.doshas.kaal_sarp.description',
        ];

        // Sade Sati: transiting Saturn in 12th/1st/2nd from natal Moon.
        $jd = AstroMath::julianDay($now->timestamp);
        $saturnSign = Vedic::signOf(Ayanamsa::sidereal($ayanamsa, Ephemeris::longitude('saturn', $jd), $jd));
        $saturnHouse = Vedic::houseOf($saturnSign, $byKey['moon']['sign']);
        $phase = match ($saturnHouse) {
            12 => 'rising',
            1 => 'peak',
            2 => 'setting',
            default => null,
        };
        $doshas[] = [
            'key' => 'sade_sati',
            'present' => $phase !== null,
            'severity' => $phase === 'peak' ? 'high' : ($phase ? 'medium' : 'none'),
            'phase' => $phase,
            'saturn_sign' => $saturnSign,
            'as_of' => $now->toIso8601String(),
            'name_key' => 'app.astrology.doshas.sade_sati.name',
            'description_key' => 'app.astrology.doshas.sade_sati.description',
        ];

        return $doshas;
    }
}
