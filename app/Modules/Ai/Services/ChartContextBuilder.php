<?php

namespace App\Modules\Ai\Services;

use App\Models\User;
use App\Modules\Astrology\Models\BirthProfile;
use App\Modules\Astrology\Services\AstrologyService;
use App\Modules\Astrology\Services\AstrologySettings;
use App\Modules\Astrology\Support\BirthInput;
use Carbon\CarbonImmutable;

/**
 * Builds the chart context sent to the AI provider from the Phase 5
 * astrology engine snapshot.
 *
 * PII MINIMIZATION: the payload contains ONLY derived chart data (signs,
 * houses, nakshatras, dasha, yogas, doshas, transits). It never includes
 * the profile name, birth date/time/place, coordinates, email or user id.
 * The snapshot's `birth` block is deliberately never read here.
 */
class ChartContextBuilder
{
    public function __construct(
        private readonly AstrologyService $astrology,
        private readonly AstrologySettings $astrologySettings,
    ) {}

    /**
     * @return array<string, mixed> PII-free chart context for one profile
     */
    public function forProfile(User $user, BirthProfile $profile): array
    {
        $data = $this->astrology->kundliData($profile->toBirthInput(), $user);

        $planets = collect($data['planets'] ?? [])->map(fn (array $p) => [
            'graha' => $p['key'] ?? null,
            'sign' => $p['sign_key'] ?? null,
            'degree_in_sign' => $p['degree_in_sign'] ?? null,
            'house' => $p['house'] ?? null,
            'nakshatra' => $p['nakshatra'] ?? null,
            'pada' => $p['pada'] ?? null,
            'retrograde' => (bool) ($p['retrograde'] ?? false),
            'dignity' => $p['dignity'] ?? null,
        ])->all();

        $moon = collect($planets)->firstWhere('graha', 'moon');
        $ascendant = $data['ascendant'] ?? [];
        $dashaCurrent = $data['dasha']['current'] ?? null;

        return [
            'ayanamsa' => $data['ayanamsa'] ?? $this->astrologySettings->ayanamsa(),
            'birth_time_reliable' => (bool) ($ascendant['reliable'] ?? true),
            'lagna' => [
                'sign' => $ascendant['sign_key'] ?? null,
                'degree_in_sign' => $ascendant['degree_in_sign'] ?? null,
                'lord' => $ascendant['lord'] ?? null,
                'nakshatra' => $ascendant['nakshatra'] ?? null,
                'pada' => $ascendant['pada'] ?? null,
            ],
            'moon' => $moon ? [
                'rashi' => $moon['sign'],
                'nakshatra' => $moon['nakshatra'],
                'pada' => $moon['pada'],
                'house' => $moon['house'],
            ] : null,
            'planets' => $planets,
            'current_dasha' => $dashaCurrent ? [
                'mahadasha' => $dashaCurrent['mahadasha'] ?? null,
                'mahadasha_end' => isset($dashaCurrent['mahadasha_end'])
                    ? substr((string) $dashaCurrent['mahadasha_end'], 0, 10) : null,
                'antardasha' => $dashaCurrent['antardasha'] ?? null,
                'antardasha_end' => isset($dashaCurrent['antardasha_end'])
                    ? substr((string) $dashaCurrent['antardasha_end'], 0, 10) : null,
                'pratyantardasha' => $dashaCurrent['pratyantardasha'] ?? null,
            ] : null,
            'yogas_present' => collect($data['yogas'] ?? [])
                ->where('present', true)->pluck('key')->values()->all(),
            'doshas' => collect($data['doshas'] ?? [])->map(fn (array $d) => [
                'key' => $d['key'] ?? null,
                'present' => (bool) ($d['present'] ?? false),
                'phase' => $d['phase'] ?? null,
            ])->all(),
            'current_transits' => $this->transits($profile, $moon['sign'] ?? null, $ascendant['sign_key'] ?? null),
        ];
    }

    /**
     * Current transiting graha signs from the built-in engine, with the
     * house counted from the natal Moon sign and from lagna. Only derived
     * signs leave this method; the profile coordinates used for the
     * calculation are never included in the result.
     *
     * @return list<array<string, mixed>>
     */
    private function transits(BirthProfile $profile, ?string $moonSign, ?string $lagnaSign): array
    {
        try {
            $now = CarbonImmutable::now('Asia/Kathmandu');
            $input = new BirthInput(
                name: '',
                gender: null,
                birthDate: $now->format('Y-m-d'),
                birthTime: $now->format('H:i'),
                timeUnknown: false,
                timeAccuracy: 'exact',
                birthPlace: '',
                countryCode: null,
                latitude: (float) $profile->latitude,
                longitude: (float) $profile->longitude,
                timezone: 'Asia/Kathmandu',
            );
            $positions = $this->astrology->provider()->getPlanetPositions(
                $input,
                $this->astrologySettings->ayanamsa(),
            );
        } catch (\Throwable) {
            return [];
        }

        $signs = \App\Modules\Astrology\Support\Vedic::SIGNS;
        $houseFrom = function (?string $fromSign, ?string $sign) use ($signs): ?int {
            if ($fromSign === null || $sign === null) {
                return null;
            }
            $from = array_search($fromSign, $signs, true);
            $to = array_search($sign, $signs, true);

            return ($from === false || $to === false) ? null : (($to - $from + 12) % 12) + 1;
        };

        return collect($positions)->map(fn (array $p) => [
            'graha' => $p['key'] ?? null,
            'sign' => $p['sign_key'] ?? null,
            'nakshatra' => $p['nakshatra'] ?? null,
            'retrograde' => (bool) ($p['retrograde'] ?? false),
            'house_from_moon' => $houseFrom($moonSign, $p['sign_key'] ?? null),
            'house_from_lagna' => $houseFrom($lagnaSign, $p['sign_key'] ?? null),
        ])->all();
    }
}
