<?php

namespace App\Modules\Astrology\Contracts;

use App\Modules\Astrology\Support\BirthInput;

/**
 * Astrology calculation provider contract (Phase 5).
 *
 * Implementations must return REAL calculated results or throw
 * AstrologyProviderException. Fabricated planetary positions, dashas,
 * scores or horoscopes are forbidden platform-wide.
 *
 * All longitudes are sidereal degrees (0–360) for the requested ayanamsa
 * unless a method documents otherwise. Houses are whole-sign.
 */
interface AstrologyProviderInterface
{
    /** Provider key recorded on reports/logs, e.g. "builtin". */
    public function key(): string;

    /** Whether the provider is configured and usable right now. */
    public function isConfigured(): bool;

    /**
     * Full kundli report data (birth summary, charts, planets, houses,
     * nakshatra, dasha, yogas, doshas, interpretation, methodology).
     *
     * @return array<string, mixed>
     */
    public function generateKundli(BirthInput $input, string $ayanamsa = 'lahiri'): array;

    /** @return list<array<string, mixed>> sidereal graha positions */
    public function getPlanetPositions(BirthInput $input, string $ayanamsa = 'lahiri'): array;

    /** @return array<string, mixed> ascendant (lagna) */
    public function getAscendant(BirthInput $input, string $ayanamsa = 'lahiri'): array;

    /** @return array<string, array<string, mixed>> D1…D60 charts */
    public function getDivisionalCharts(BirthInput $input, string $ayanamsa = 'lahiri'): array;

    /** @return array<string, mixed> Vimshottari maha/antar/pratyantar */
    public function getDasha(BirthInput $input, string $ayanamsa = 'lahiri'): array;

    /** @return array<string, mixed> Moon nakshatra/pada details */
    public function getNakshatra(BirthInput $input, string $ayanamsa = 'lahiri'): array;

    /** @return list<array<string, mixed>> */
    public function getYogas(BirthInput $input, string $ayanamsa = 'lahiri'): array;

    /** @return list<array<string, mixed>> */
    public function getDoshas(BirthInput $input, string $ayanamsa = 'lahiri'): array;

    /**
     * Ashtakoota matchmaking + Mangal dosha comparison.
     * Partner A takes the classical groom role in asymmetric tables.
     *
     * @return array<string, mixed>
     */
    public function getMatchmaking(BirthInput $a, BirthInput $b, string $ayanamsa = 'lahiri'): array;

    /** @return array<string, mixed> */
    public function getPanchang(string $date, float $latitude, float $longitude, string $timezone, string $ayanamsa = 'lahiri', ?string $place = null): array;

    /** @return array<string, mixed> */
    public function getMuhurat(string $date, float $latitude, float $longitude, string $timezone, string $ayanamsa = 'lahiri', ?string $place = null): array;

    /**
     * Editorial horoscope content for a sign/period/locale, or null when
     * nothing is published. Editorial content is clearly distinguished
     * from calculated results and is never fabricated.
     *
     * @return array<string, mixed>|null
     */
    public function getHoroscope(string $sign, string $period, string $locale): ?array;
}
