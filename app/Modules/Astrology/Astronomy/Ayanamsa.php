<?php

namespace App\Modules\Astrology\Astronomy;

/**
 * Sidereal ayanamsa models. Each is a J2000.0 constant plus the mean
 * precession rate (~50.29″/year). Lahiri is the platform default, as used
 * by the Indian national calendar / Rashtriya Panchang.
 */
final class Ayanamsa
{
    /** key => ayanamsa in degrees at J2000.0 (JD 2451545.0) */
    public const MODELS = [
        'lahiri' => 23.853056,        // 23°51′11″
        'raman' => 22.460000,         // B. V. Raman
        'kp' => 23.716667,            // Krishnamurti (KP)
        'fagan_bradley' => 24.736111, // Fagan–Bradley (western sidereal)
    ];

    private const RATE_PER_YEAR = 50.29 / 3600.0;

    public static function isSupported(string $key): bool
    {
        return array_key_exists($key, self::MODELS);
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::MODELS);
    }

    public static function degrees(string $key, float $jd): float
    {
        $base = self::MODELS[$key] ?? self::MODELS['lahiri'];
        $years = ($jd - 2451545.0) / 365.25;

        return $base + self::RATE_PER_YEAR * $years;
    }

    /** Convert a tropical longitude to sidereal for the given ayanamsa. */
    public static function sidereal(string $key, float $tropicalLongitude, float $jd): float
    {
        return AstroMath::norm360($tropicalLongitude - self::degrees($key, $jd));
    }
}
