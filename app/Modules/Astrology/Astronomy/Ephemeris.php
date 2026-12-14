<?php

namespace App\Modules\Astrology\Astronomy;

/**
 * Built-in ephemeris: geocentric tropical ecliptic longitudes.
 *
 * - Sun: Meeus low-precision series (accuracy ~0.01°).
 * - Moon: Meeus truncated periodic series (accuracy a few arcminutes).
 * - Mercury–Saturn: JPL Keplerian elements + rates (valid 1800–2050,
 *   Standish 1992, Table 1), heliocentric → geocentric conversion
 *   (arcminute-class; no perturbation terms, so Jupiter/Saturn can be
 *   off by several arcminutes near conjunctions).
 * - Rahu/Ketu: mean lunar node (Meeus), Ketu opposite.
 *
 * These are real astronomical calculations with documented accuracy —
 * never fabricated values. See docs/PHASE_5.md.
 */
final class Ephemeris
{
    /**
     * JPL Keplerian elements at J2000 and rates per Julian century:
     * [a (AU), e, I (deg), L (deg), ϖ (deg), Ω (deg)] and rates.
     * 'earth' is the Earth–Moon barycentre row used for geocentric conversion.
     */
    private const ELEMENTS = [
        'mercury' => [[0.38709927, 0.20563593, 7.00497902, 252.25032350, 77.45779628, 48.33076593],
            [0.00000037, 0.00001906, -0.00594749, 149472.67411175, 0.16047689, -0.12534081]],
        'venus' => [[0.72333566, 0.00677672, 3.39467605, 181.97909950, 131.60246718, 76.67984255],
            [0.00000390, -0.00004107, -0.00078890, 58517.81538729, 0.00268329, -0.27769418]],
        'earth' => [[1.00000261, 0.01671123, -0.00001531, 100.46457166, 102.93768193, 0.0],
            [0.00000562, -0.00004392, -0.01294668, 35999.37244981, 0.32327364, 0.0]],
        'mars' => [[1.52371034, 0.09339410, 1.84969142, -4.55343205, -23.94362959, 49.55953891],
            [0.00001847, 0.00007882, -0.00813131, 19140.30268499, 0.44441088, -0.29257343]],
        'jupiter' => [[5.20288700, 0.04838624, 1.30439695, 34.39644051, 14.72847983, 100.47390909],
            [-0.00011607, -0.00013253, -0.00183714, 3034.74612775, 0.21252668, 0.20469106]],
        'saturn' => [[9.53667594, 0.05386179, 2.48599187, 49.95424423, 92.59887831, 113.66242448],
            [-0.00125060, -0.00050991, 0.00193609, 1222.49362201, -0.41897216, -0.28867794]],
    ];

    /** Meeus Table 47.A main periodic terms for Moon longitude: [D, M, M′, F, Σl (1e-6 deg)]. */
    private const MOON_TERMS = [
        [0, 0, 1, 0, 6288774], [2, 0, -1, 0, 1274027], [2, 0, 0, 0, 658314],
        [0, 0, 2, 0, 213618], [0, 1, 0, 0, -185116], [0, 0, 0, 2, -114332],
        [2, 0, -2, 0, 58793], [2, -1, -1, 0, 57066], [2, 0, 1, 0, 53322],
        [2, -1, 0, 0, 45758], [0, 1, -1, 0, -40923], [1, 0, 0, 0, -34720],
        [0, 1, 1, 0, -30383], [2, 0, 0, -2, 15327], [0, 0, 1, 2, -12528],
        [0, 0, 1, -2, 10980], [4, 0, -1, 0, 10675], [0, 0, 3, 0, 10034],
        [4, 0, -2, 0, 8548], [2, 1, -1, 0, -7888], [2, 1, 0, 0, -6766],
        [1, 0, -1, 0, -5163], [1, 1, 0, 0, 4987], [2, -1, 1, 0, 4036],
        [2, 0, 2, 0, 3994], [4, 0, 0, 0, 3861], [2, 0, -3, 0, 3665],
        [0, 1, -2, 0, -2689], [2, 0, -1, 2, -2602], [2, -1, -2, 0, 2390],
        [0, 2, 0, 0, -2348], [2, 0, 1, -2, 2236], [0, 1, 2, 0, -2120],
        [0, 2, -1, 0, -2069], [2, -2, 0, 0, 2048], [2, 0, -2, 2, -1773],
        [2, 0, 0, 2, -1595], [4, -1, -1, 0, 1215], [0, 0, 2, 2, -1110],
        [3, 0, -1, 0, -892], [2, 1, 1, 0, -810], [4, -1, -2, 0, 759],
        [0, 2, -2, 0, -713], [2, 2, -1, 0, -700], [2, 1, -2, 0, 691],
        [2, -1, 0, -2, 596], [4, 0, 1, 0, 549], [0, 0, 4, 0, 537],
        [4, 1, 0, 0, 520], [1, 0, -2, 0, -487], [2, 1, 0, -2, -399],
        [0, 0, 2, -2, -381], [1, 1, 1, 0, 351], [3, -2, -1, 0, -340],
        [4, 0, -3, 0, 330], [2, -1, 2, 0, 327], [0, 2, 1, 0, -323],
        [1, 1, -1, 0, 299], [2, 0, 3, 0, 294],
    ];

    /** Apparent geocentric tropical longitude of the Sun (Meeus ch. 25). */
    public static function sunLongitude(float $jd): float
    {
        $t = AstroMath::centuries($jd);
        $l0 = AstroMath::norm360(280.46646 + $t * (36000.76983 + 0.0003032 * $t));
        $m = 357.52911 + $t * (35999.05029 - 0.0001537 * $t);
        $c = (1.914602 - $t * (0.004817 + 0.000014 * $t)) * AstroMath::sind($m)
            + (0.019993 - 0.000101 * $t) * AstroMath::sind(2 * $m)
            + 0.000289 * AstroMath::sind(3 * $m);
        $true = $l0 + $c;
        $omega = 125.04 - 1934.136 * $t;

        return AstroMath::norm360($true - 0.00569 - 0.00478 * AstroMath::sind($omega));
    }

    /** Geocentric tropical longitude of the Moon (Meeus ch. 47, truncated). */
    public static function moonLongitude(float $jd): float
    {
        $t = AstroMath::centuries($jd);
        $lp = AstroMath::norm360(218.3164477 + 481267.88123421 * $t
            - 0.0015786 * $t ** 2 + $t ** 3 / 538841 - $t ** 4 / 65194000);
        $d = AstroMath::norm360(297.8501921 + 445267.1114034 * $t
            - 0.0018819 * $t ** 2 + $t ** 3 / 545868 - $t ** 4 / 113065209);
        $m = AstroMath::norm360(357.5291092 + 35999.0502909 * $t
            - 0.0001536 * $t ** 2 + $t ** 3 / 24490000);
        $mp = AstroMath::norm360(134.9633964 + 477198.8675055 * $t
            + 0.0087414 * $t ** 2 + $t ** 3 / 69699 - $t ** 4 / 14712000);
        $f = AstroMath::norm360(93.2720950 + 483202.0175233 * $t
            - 0.0036539 * $t ** 2 - $t ** 3 / 3526000 + $t ** 4 / 863310000);
        $e = 1 - 0.002516 * $t - 0.0000074 * $t ** 2;

        $sum = 0.0;
        foreach (self::MOON_TERMS as [$cd, $cm, $cmp, $cf, $coeff]) {
            $factor = match (abs($cm)) {
                1 => $e,
                2 => $e * $e,
                default => 1.0,
            };
            $sum += $coeff * $factor * AstroMath::sind($cd * $d + $cm * $m + $cmp * $mp + $cf * $f);
        }

        return AstroMath::norm360($lp + $sum / 1000000.0);
    }

    /** Mean longitude of the Moon's ascending node (Rahu), Meeus ch. 47. */
    public static function meanNodeLongitude(float $jd): float
    {
        $t = AstroMath::centuries($jd);

        return AstroMath::norm360(125.0445479 - 1934.1362891 * $t
            + 0.0020754 * $t ** 2 + $t ** 3 / 467441 - $t ** 4 / 60616000);
    }

    /**
     * Heliocentric ecliptic rectangular coordinates (AU, J2000 ecliptic)
     * from Keplerian elements.
     *
     * @return array{0: float, 1: float, 2: float}
     */
    private static function heliocentric(string $body, float $jd): array
    {
        [$base, $rates] = self::ELEMENTS[$body];
        $t = AstroMath::centuries($jd);
        [$a, $e, $inc, $l, $varpi, $node] = array_map(
            fn (int $i) => $base[$i] + $rates[$i] * $t,
            range(0, 5),
        );
        $omega = $varpi - $node;          // argument of perihelion
        $meanAnomaly = AstroMath::norm360($l - $varpi);

        // Solve Kepler's equation (degrees), Newton iterations.
        $eStar = rad2deg($e);
        $eccAnomaly = $meanAnomaly + $eStar * AstroMath::sind($meanAnomaly);
        for ($i = 0; $i < 12; $i++) {
            $delta = ($meanAnomaly - ($eccAnomaly - $eStar * AstroMath::sind($eccAnomaly)))
                / (1 - $e * AstroMath::cosd($eccAnomaly));
            $eccAnomaly += $delta;
            if (abs($delta) < 1e-9) {
                break;
            }
        }

        $xp = $a * (AstroMath::cosd($eccAnomaly) - $e);
        $yp = $a * sqrt(1 - $e * $e) * AstroMath::sind($eccAnomaly);

        $cosO = AstroMath::cosd($node);
        $sinO = AstroMath::sind($node);
        $cosI = AstroMath::cosd($inc);
        $sinI = AstroMath::sind($inc);
        $cosW = AstroMath::cosd($omega);
        $sinW = AstroMath::sind($omega);

        return [
            ($cosW * $cosO - $sinW * $sinO * $cosI) * $xp + (-$sinW * $cosO - $cosW * $sinO * $cosI) * $yp,
            ($cosW * $sinO + $sinW * $cosO * $cosI) * $xp + (-$sinW * $sinO + $cosW * $cosO * $cosI) * $yp,
            ($sinW * $sinI) * $xp + ($cosW * $sinI) * $yp,
        ];
    }

    /** Geocentric tropical longitude for mercury/venus/mars/jupiter/saturn. */
    public static function planetLongitude(string $planet, float $jd): float
    {
        [$px, $py] = self::heliocentric($planet, $jd);
        [$ex, $ey] = self::heliocentric('earth', $jd);

        return AstroMath::norm360(rad2deg(atan2($py - $ey, $px - $ex)));
    }

    /**
     * Tropical longitude of any of the nine grahas.
     */
    public static function longitude(string $graha, float $jd): float
    {
        return match ($graha) {
            'sun' => self::sunLongitude($jd),
            'moon' => self::moonLongitude($jd),
            'rahu' => self::meanNodeLongitude($jd),
            'ketu' => AstroMath::norm360(self::meanNodeLongitude($jd) + 180.0),
            default => self::planetLongitude($graha, $jd),
        };
    }

    /**
     * Apparent retrograde status from the sign of the longitude derivative
     * over ±12 hours. Sun/Moon are never retrograde; mean Rahu/Ketu always
     * move backwards.
     */
    public static function isRetrograde(string $graha, float $jd): bool
    {
        if (in_array($graha, ['sun', 'moon'], true)) {
            return false;
        }
        if (in_array($graha, ['rahu', 'ketu'], true)) {
            return true;
        }
        $before = self::longitude($graha, $jd - 0.5);
        $after = self::longitude($graha, $jd + 0.5);

        return AstroMath::angleDiff($after, $before) < 0;
    }
}
