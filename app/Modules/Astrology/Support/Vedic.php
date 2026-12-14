<?php

namespace App\Modules\Astrology\Support;

use App\Modules\Astrology\Astronomy\AstroMath;

/**
 * Static Vedic reference data (names are translation keys / canonical
 * Sanskrit names; no calculation logic beyond lookup tables).
 */
final class Vedic
{
    /** @var list<string> graha keys in display order */
    public const GRAHAS = ['sun', 'moon', 'mars', 'mercury', 'jupiter', 'venus', 'saturn', 'rahu', 'ketu'];

    public const GRAHA_ABBR = [
        'sun' => 'Su', 'moon' => 'Mo', 'mars' => 'Ma', 'mercury' => 'Me',
        'jupiter' => 'Ju', 'venus' => 'Ve', 'saturn' => 'Sa', 'rahu' => 'Ra', 'ketu' => 'Ke',
    ];

    /** Sign index 0=Aries … 11=Pisces. */
    public const SIGNS = [
        'aries', 'taurus', 'gemini', 'cancer', 'leo', 'virgo',
        'libra', 'scorpio', 'sagittarius', 'capricorn', 'aquarius', 'pisces',
    ];

    public const SIGN_LORDS = [
        'mars', 'venus', 'mercury', 'moon', 'sun', 'mercury',
        'venus', 'mars', 'jupiter', 'saturn', 'saturn', 'jupiter',
    ];

    /** movable / fixed / dual */
    public const SIGN_QUALITY = [
        'movable', 'fixed', 'dual', 'movable', 'fixed', 'dual',
        'movable', 'fixed', 'dual', 'movable', 'fixed', 'dual',
    ];

    /** fire / earth / air / water */
    public const SIGN_ELEMENT = [
        'fire', 'earth', 'air', 'water', 'fire', 'earth',
        'air', 'water', 'fire', 'earth', 'air', 'water',
    ];

    /** Exaltation sign index per graha (Rahu/Ketu vary by tradition; Gemini/Sagittarius used). */
    public const EXALTATION = [
        'sun' => 0, 'moon' => 1, 'mars' => 9, 'mercury' => 5, 'jupiter' => 3,
        'venus' => 11, 'saturn' => 6, 'rahu' => 2, 'ketu' => 8,
    ];

    /** Own sign indices per graha. */
    public const OWN_SIGNS = [
        'sun' => [4], 'moon' => [3], 'mars' => [0, 7], 'mercury' => [2, 5],
        'jupiter' => [8, 11], 'venus' => [1, 6], 'saturn' => [9, 10],
        'rahu' => [10], 'ketu' => [7],
    ];

    /** Nakshatra names (canonical), index 0=Ashwini. */
    public const NAKSHATRAS = [
        'Ashwini', 'Bharani', 'Krittika', 'Rohini', 'Mrigashira', 'Ardra',
        'Punarvasu', 'Pushya', 'Ashlesha', 'Magha', 'Purva Phalguni', 'Uttara Phalguni',
        'Hasta', 'Chitra', 'Swati', 'Vishakha', 'Anuradha', 'Jyeshtha',
        'Mula', 'Purva Ashadha', 'Uttara Ashadha', 'Shravana', 'Dhanishta', 'Shatabhisha',
        'Purva Bhadrapada', 'Uttara Bhadrapada', 'Revati',
    ];

    /** Vimshottari lord cycle starting at Ashwini (Ketu). */
    public const DASHA_LORDS = ['ketu', 'venus', 'sun', 'moon', 'mars', 'rahu', 'jupiter', 'saturn', 'mercury'];

    /** Vimshottari years per lord (total 120). */
    public const DASHA_YEARS = [
        'ketu' => 7, 'venus' => 20, 'sun' => 6, 'moon' => 10, 'mars' => 7,
        'rahu' => 18, 'jupiter' => 16, 'saturn' => 19, 'mercury' => 17,
    ];

    /** Gana per nakshatra: deva / manushya / rakshasa. */
    public const NAKSHATRA_GANA = [
        'deva', 'manushya', 'rakshasa', 'manushya', 'deva', 'manushya',
        'deva', 'deva', 'rakshasa', 'rakshasa', 'manushya', 'manushya',
        'deva', 'rakshasa', 'deva', 'rakshasa', 'deva', 'rakshasa',
        'rakshasa', 'manushya', 'manushya', 'deva', 'rakshasa', 'rakshasa',
        'manushya', 'manushya', 'deva',
    ];

    /** Nadi per nakshatra: adi / madhya / antya. */
    public const NAKSHATRA_NADI = [
        'adi', 'madhya', 'antya', 'antya', 'madhya', 'adi',
        'adi', 'madhya', 'antya', 'antya', 'madhya', 'adi',
        'adi', 'madhya', 'antya', 'antya', 'madhya', 'adi',
        'adi', 'madhya', 'antya', 'antya', 'madhya', 'adi',
        'adi', 'madhya', 'antya',
    ];

    /** Yoni animal per nakshatra: [animal, gender m/f]. */
    public const NAKSHATRA_YONI = [
        ['horse', 'm'], ['elephant', 'm'], ['sheep', 'f'], ['snake', 'm'], ['snake', 'f'],
        ['dog', 'f'], ['cat', 'f'], ['sheep', 'm'], ['cat', 'm'], ['rat', 'm'],
        ['rat', 'f'], ['cow', 'm'], ['buffalo', 'f'], ['tiger', 'f'], ['buffalo', 'm'],
        ['tiger', 'm'], ['deer', 'f'], ['deer', 'm'], ['dog', 'm'], ['monkey', 'm'],
        ['mongoose', 'm'], ['monkey', 'f'], ['lion', 'f'], ['horse', 'f'], ['lion', 'm'],
        ['cow', 'f'], ['elephant', 'f'],
    ];

    /** Natural friendship: graha => [friends, enemies] (rest neutral). */
    public const FRIENDSHIP = [
        'sun' => [['moon', 'mars', 'jupiter'], ['venus', 'saturn']],
        'moon' => [['sun', 'mercury'], []],
        'mars' => [['sun', 'moon', 'jupiter'], ['mercury']],
        'mercury' => [['sun', 'venus'], ['moon']],
        'jupiter' => [['sun', 'moon', 'mars'], ['mercury', 'venus']],
        'venus' => [['mercury', 'saturn'], ['sun', 'moon']],
        'saturn' => [['mercury', 'venus'], ['sun', 'moon', 'mars']],
    ];

    public static function signOf(float $siderealLongitude): int
    {
        return ((int) floor(AstroMath::norm360($siderealLongitude) / 30.0)) % 12;
    }

    public static function degreeInSign(float $siderealLongitude): float
    {
        return fmod(AstroMath::norm360($siderealLongitude), 30.0);
    }

    /** @return array{index: int, name: string, lord: string, pada: int, fraction: float} */
    public static function nakshatraOf(float $siderealLongitude): array
    {
        $span = 360.0 / 27.0;
        $lon = AstroMath::norm360($siderealLongitude);
        $index = ((int) floor($lon / $span)) % 27;
        $within = $lon - $index * $span;

        return [
            'index' => $index,
            'name' => self::NAKSHATRAS[$index],
            'lord' => self::DASHA_LORDS[$index % 9],
            'pada' => min(4, (int) floor($within / ($span / 4)) + 1),
            'fraction' => $within / $span,
        ];
    }

    /** Sign-level dignity: exalted / debilitated / own / neutral. */
    public static function dignity(string $graha, int $sign): string
    {
        if ((self::EXALTATION[$graha] ?? null) === $sign) {
            return 'exalted';
        }
        if (isset(self::EXALTATION[$graha]) && (self::EXALTATION[$graha] + 6) % 12 === $sign) {
            return 'debilitated';
        }
        if (in_array($sign, self::OWN_SIGNS[$graha] ?? [], true)) {
            return 'own';
        }

        return 'neutral';
    }

    /** Whole-sign house (1–12) of a sign counted from the ascendant sign. */
    public static function houseOf(int $sign, int $ascendantSign): int
    {
        return (($sign - $ascendantSign) % 12 + 12) % 12 + 1;
    }
}
