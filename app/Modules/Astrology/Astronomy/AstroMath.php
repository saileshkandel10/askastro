<?php

namespace App\Modules\Astrology\Astronomy;

/**
 * Low-level astronomical helpers for the built-in calculation engine.
 *
 * Accuracy notes (documented honestly, Phase 5): positions are computed
 * from published truncated series (Meeus, "Astronomical Algorithms") and
 * JPL Keplerian orbital elements. Expected accuracy for 1800–2050 is
 * arcminute-class for the Sun and planets and a few arcminutes for the
 * Moon. ΔT (TT−UTC, ~69s in 2026) is ignored, which shifts the Moon by
 * under 1 arcminute. This is NOT Swiss-Ephemeris arcsecond precision and
 * reports say so in their methodology section.
 */
final class AstroMath
{
    public static function norm360(float $deg): float
    {
        $d = fmod($deg, 360.0);

        return $d < 0 ? $d + 360.0 : $d;
    }

    /** Signed smallest angular difference a−b in (−180, 180]. */
    public static function angleDiff(float $a, float $b): float
    {
        $d = self::norm360($a - $b);

        return $d > 180.0 ? $d - 360.0 : $d;
    }

    public static function julianDay(int $unixTimestamp): float
    {
        return $unixTimestamp / 86400.0 + 2440587.5;
    }

    /** Julian centuries from J2000.0 (JD 2451545.0). */
    public static function centuries(float $jd): float
    {
        return ($jd - 2451545.0) / 36525.0;
    }

    public static function sind(float $deg): float
    {
        return sin(deg2rad($deg));
    }

    public static function cosd(float $deg): float
    {
        return cos(deg2rad($deg));
    }

    /** Mean obliquity of the ecliptic in degrees (Meeus 22.2). */
    public static function obliquity(float $jd): float
    {
        $t = self::centuries($jd);

        return 23.4392911111 - (46.8150 * $t + 0.00059 * $t * $t - 0.001813 * $t ** 3) / 3600.0;
    }

    /** Greenwich Mean Sidereal Time in degrees (Meeus 12.4). */
    public static function gmst(float $jd): float
    {
        $t = self::centuries($jd);

        return self::norm360(
            280.46061837
            + 360.98564736629 * ($jd - 2451545.0)
            + 0.000387933 * $t * $t
            - $t ** 3 / 38710000.0
        );
    }

    /** Local sidereal time in degrees; longitude east-positive. */
    public static function lst(float $jd, float $longitude): float
    {
        return self::norm360(self::gmst($jd) + $longitude);
    }

    /**
     * Tropical ascendant (lagna) longitude in degrees from local sidereal
     * time, geographic latitude and obliquity.
     */
    public static function ascendant(float $jd, float $latitude, float $longitude): float
    {
        $ramc = self::lst($jd, $longitude);
        $eps = self::obliquity($jd);
        $y = self::cosd($ramc);
        $x = -(self::sind($ramc) * self::cosd($eps) + tan(deg2rad($latitude)) * self::sind($eps));

        return self::norm360(rad2deg(atan2($y, $x)));
    }

    /**
     * NOAA solar calculation: sunrise/sunset in UTC minutes from midnight
     * of the given UTC date, or null for polar day/night.
     *
     * @return array{sunrise_utc_minutes: float, sunset_utc_minutes: float, solar_noon_utc_minutes: float}|null
     */
    public static function sunriseSunsetUtc(int $year, int $month, int $day, float $latitude, float $longitude): ?array
    {
        $date = new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day), new \DateTimeZone('UTC'));
        $dayOfYear = (int) $date->format('z') + 1;
        $leap = ((int) $date->format('L')) === 1;
        $gamma = 2 * M_PI / ($leap ? 366 : 365) * ($dayOfYear - 1 + 0.5);

        $eqTime = 229.18 * (0.000075 + 0.001868 * cos($gamma) - 0.032077 * sin($gamma)
            - 0.014615 * cos(2 * $gamma) - 0.040849 * sin(2 * $gamma));
        $decl = 0.006918 - 0.399912 * cos($gamma) + 0.070257 * sin($gamma)
            - 0.006758 * cos(2 * $gamma) + 0.000907 * sin(2 * $gamma)
            - 0.002697 * cos(3 * $gamma) + 0.00148 * sin(3 * $gamma);

        $latRad = deg2rad($latitude);
        $cosHa = cos(deg2rad(90.833)) / (cos($latRad) * cos($decl)) - tan($latRad) * tan($decl);
        if ($cosHa > 1.0 || $cosHa < -1.0) {
            return null; // polar night / polar day
        }
        $haDeg = rad2deg(acos($cosHa));

        $solarNoon = 720 - 4 * $longitude - $eqTime;

        return [
            'sunrise_utc_minutes' => $solarNoon - 4 * $haDeg,
            'sunset_utc_minutes' => $solarNoon + 4 * $haDeg,
            'solar_noon_utc_minutes' => $solarNoon,
        ];
    }
}
