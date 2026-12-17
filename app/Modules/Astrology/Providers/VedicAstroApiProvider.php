<?php

namespace App\Modules\Astrology\Providers;

use App\Modules\Astrology\Contracts\AstrologyProviderInterface;
use App\Modules\Astrology\Exceptions\AstrologyProviderException;
use App\Modules\Astrology\Services\AstrologySettings;
use App\Modules\Astrology\Support\BirthInput;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Adapter for VedicAstroAPI — the external provider recommended in
 * docs/astrology/provider-evaluation.md (only evaluated vendor listing
 * Nepali output; flat per-call pricing).
 *
 * Credentials live server-side in encrypted settings. When unconfigured
 * every method throws AstrologyProviderException(notConfigured) so the
 * platform returns an honest 503 — never fabricated data. Endpoint paths
 * follow the vendor's published v3-json catalogue and MUST be re-verified
 * against the trial account before enabling in production (the vendor
 * publishes a Postman collection, no OpenAPI spec).
 */
class VedicAstroApiProvider implements AstrologyProviderInterface
{
    public function __construct(private readonly AstrologySettings $settings) {}

    public function key(): string
    {
        return 'vedicastroapi';
    }

    public function isConfigured(): bool
    {
        return $this->settings->externalApiKey() !== '';
    }

    public function generateKundli(BirthInput $input, string $ayanamsa = 'lahiri'): array
    {
        $planets = $this->getPlanetPositions($input, $ayanamsa);

        return [
            'provider' => $this->key(),
            'ayanamsa' => $ayanamsa,
            'birth' => $input->toArray(),
            'planets' => $planets,
            'calculated' => true,
            'methodology' => [
                'provider' => $this->key(),
                'ayanamsa' => $ayanamsa,
                'accuracy_key' => 'app.astrology.methodology.accuracy_external',
            ],
        ];
    }

    public function getPlanetPositions(BirthInput $input, string $ayanamsa = 'lahiri'): array
    {
        $response = $this->call('horoscope/planet-details', $this->birthParams($input));
        $rows = $response['response'] ?? $response['data'] ?? null;
        if (! is_array($rows)) {
            throw new AstrologyProviderException('VedicAstroAPI returned an unusable planet-details payload.', $this->key());
        }

        // Preserve the provider's actual calculated results; map only the
        // fields we can identify with confidence.
        $planets = [];
        foreach ($rows as $row) {
            if (! is_array($row) || ! isset($row['name'])) {
                continue;
            }
            $planets[] = [
                'key' => strtolower((string) $row['name']),
                'longitude' => isset($row['full_degree']) ? (float) $row['full_degree'] : null,
                'sign' => isset($row['zodiac']) ? ((int) $row['zodiac'] - 1) : null,
                'degree_in_sign' => isset($row['norm_degree']) ? (float) $row['norm_degree'] : null,
                'nakshatra' => $row['nakshatra'] ?? null,
                'pada' => isset($row['nakshatra_pada']) ? (int) $row['nakshatra_pada'] : null,
                'retrograde' => (bool) ($row['is_retro'] ?? false),
                'raw' => $row,
            ];
        }
        if ($planets === []) {
            throw new AstrologyProviderException('VedicAstroAPI planet-details contained no planets.', $this->key());
        }

        return $planets;
    }

    public function getAscendant(BirthInput $input, string $ayanamsa = 'lahiri'): array
    {
        $planets = $this->getPlanetPositions($input, $ayanamsa);
        $ascendant = collect($planets)->firstWhere('key', 'ascendant');
        if ($ascendant === null) {
            throw new AstrologyProviderException('VedicAstroAPI response had no ascendant.', $this->key());
        }

        return $ascendant;
    }

    public function getDivisionalCharts(BirthInput $input, string $ayanamsa = 'lahiri'): array
    {
        throw new AstrologyProviderException(
            'VedicAstroAPI divisional-chart mapping is not enabled; verify endpoints on the trial account first.',
            $this->key(),
        );
    }

    public function getDasha(BirthInput $input, string $ayanamsa = 'lahiri'): array
    {
        return $this->call('dasha/maha-dasha', $this->birthParams($input));
    }

    public function getNakshatra(BirthInput $input, string $ayanamsa = 'lahiri'): array
    {
        $moon = collect($this->getPlanetPositions($input, $ayanamsa))->firstWhere('key', 'moon');
        if ($moon === null) {
            throw new AstrologyProviderException('VedicAstroAPI response had no Moon.', $this->key());
        }

        return ['name' => $moon['nakshatra'], 'pada' => $moon['pada'], 'moon_sign' => $moon['sign']];
    }

    public function getYogas(BirthInput $input, string $ayanamsa = 'lahiri'): array
    {
        throw new AstrologyProviderException('VedicAstroAPI yoga mapping is not enabled yet.', $this->key());
    }

    public function getDoshas(BirthInput $input, string $ayanamsa = 'lahiri'): array
    {
        return $this->call('dosha/mangal-dosha', $this->birthParams($input));
    }

    public function getMatchmaking(BirthInput $a, BirthInput $b, string $ayanamsa = 'lahiri'): array
    {
        return $this->call('matching/ashtakoot', [
            'boy_dob' => $a->birthDate, 'boy_tob' => $a->birthTime ?? '12:00',
            'boy_lat' => $a->latitude, 'boy_lon' => $a->longitude, 'boy_tz' => $this->tzOffset($a),
            'girl_dob' => $b->birthDate, 'girl_tob' => $b->birthTime ?? '12:00',
            'girl_lat' => $b->latitude, 'girl_lon' => $b->longitude, 'girl_tz' => $this->tzOffset($b),
        ]);
    }

    public function getPanchang(string $date, float $latitude, float $longitude, string $timezone, string $ayanamsa = 'lahiri', ?string $place = null): array
    {
        return $this->call('panchang/panchang', [
            'date' => $date, 'lat' => $latitude, 'lon' => $longitude,
            'tz' => $this->offsetFor($date, $timezone),
        ]);
    }

    public function getMuhurat(string $date, float $latitude, float $longitude, string $timezone, string $ayanamsa = 'lahiri', ?string $place = null): array
    {
        return $this->call('panchang/choghadiya', [
            'date' => $date, 'lat' => $latitude, 'lon' => $longitude,
            'tz' => $this->offsetFor($date, $timezone),
        ]);
    }

    public function getHoroscope(string $sign, string $period, string $locale): ?array
    {
        // Editorial horoscopes stay platform-managed even when the
        // external provider is selected, so content is never silently
        // sourced from a third party.
        return app(BuiltinAstrologyProvider::class)->getHoroscope($sign, $period, $locale);
    }

    /** @param array<string, mixed> $params */
    private function call(string $endpoint, array $params): array
    {
        if (! $this->isConfigured()) {
            throw AstrologyProviderException::notConfigured($this->key());
        }
        $base = rtrim($this->settings->externalBaseUrl(), '/');
        try {
            $response = Http::timeout(20)->connectTimeout(5)->retry(2, 200, throw: false)->acceptJson()->get("{$base}/{$endpoint}", $params + [
                'api_key' => $this->settings->externalApiKey(),
                'lang' => 'en',
            ]);
        } catch (Throwable $e) {
            throw new AstrologyProviderException('VedicAstroAPI request failed: '.$e->getMessage(), $this->key());
        }
        if (! $response->successful() || ! is_array($response->json())) {
            throw new AstrologyProviderException(
                "VedicAstroAPI {$endpoint} returned HTTP {$response->status()}.",
                $this->key(),
            );
        }

        return $response->json();
    }

    /** @return array<string, mixed> */
    private function birthParams(BirthInput $input): array
    {
        return [
            'dob' => $input->birthDate,
            'tob' => $input->birthTime ?? '12:00',
            'lat' => $input->latitude,
            'lon' => $input->longitude,
            'tz' => $this->tzOffset($input),
        ];
    }

    private function tzOffset(BirthInput $input): float
    {
        return $input->localInstant()->offset / 3600.0;
    }

    private function offsetFor(string $date, string $timezone): float
    {
        return (new \DateTimeImmutable($date, new \DateTimeZone($timezone)))->getOffset() / 3600.0;
    }
}
