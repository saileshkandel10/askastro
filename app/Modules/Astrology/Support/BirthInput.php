<?php

namespace App\Modules\Astrology\Support;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Normalized birth data for calculations. Converts local birth date/time
 * + IANA timezone to a UTC instant (DST handled by the tz database).
 *
 * Unknown birth time: the documented convention is local noon. Lagna and
 * houses are then unreliable and every report carries an explicit
 * warning — the result is never presented as exact.
 */
final class BirthInput
{
    public function __construct(
        public readonly string $name,
        public readonly ?string $gender,
        public readonly string $birthDate,       // Y-m-d local
        public readonly ?string $birthTime,      // H:i local, null when unknown
        public readonly bool $timeUnknown,
        public readonly string $timeAccuracy,    // exact|approximate|unknown
        public readonly string $birthPlace,
        public readonly ?string $countryCode,
        public readonly float $latitude,
        public readonly float $longitude,
        public readonly string $timezone,
    ) {
        if ($latitude < -90 || $latitude > 90) {
            throw new InvalidArgumentException('Latitude must be between -90 and 90.');
        }
        if ($longitude < -180 || $longitude > 180) {
            throw new InvalidArgumentException('Longitude must be between -180 and 180.');
        }
        if (! in_array($timezone, timezone_identifiers_list(), true)) {
            throw new InvalidArgumentException("Unknown timezone: {$timezone}");
        }
    }

    /** @param array<string, mixed> $data validated profile/request data */
    public static function fromArray(array $data): self
    {
        $timeUnknown = (bool) ($data['time_unknown'] ?? false) || empty($data['birth_time']);

        return new self(
            name: (string) ($data['name'] ?? ''),
            gender: $data['gender'] ?? null,
            birthDate: (string) $data['birth_date'],
            birthTime: $timeUnknown ? null : substr((string) $data['birth_time'], 0, 5),
            timeUnknown: $timeUnknown,
            timeAccuracy: $timeUnknown ? 'unknown' : (string) ($data['time_accuracy'] ?? 'exact'),
            birthPlace: (string) ($data['birth_place'] ?? ''),
            countryCode: $data['country_code'] ?? null,
            latitude: (float) $data['latitude'],
            longitude: (float) $data['longitude'],
            timezone: (string) ($data['timezone'] ?? 'Asia/Kathmandu'),
        );
    }

    /** Local birth instant; noon convention when time is unknown. */
    public function localInstant(): CarbonImmutable
    {
        $time = $this->timeUnknown ? '12:00' : ($this->birthTime ?? '12:00');

        return CarbonImmutable::createFromFormat('Y-m-d H:i', "{$this->birthDate} {$time}", $this->timezone);
    }

    public function utcInstant(): CarbonImmutable
    {
        return $this->localInstant()->utc();
    }

    /** @return list<string> translation keys of warnings that must be shown */
    public function warnings(): array
    {
        $warnings = [];
        if ($this->timeUnknown) {
            $warnings[] = 'app.astrology.warnings.time_unknown';
        } elseif ($this->timeAccuracy === 'approximate') {
            $warnings[] = 'app.astrology.warnings.time_approximate';
        }

        return $warnings;
    }

    /** Stable hash of the calculation inputs (reproducibility/cache key). */
    public function hash(string $ayanamsa): string
    {
        return hash('sha256', json_encode([
            $this->birthDate, $this->birthTime, $this->timeUnknown,
            round($this->latitude, 6), round($this->longitude, 6),
            $this->timezone, $ayanamsa,
        ]));
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'gender' => $this->gender,
            'birth_date' => $this->birthDate,
            'birth_time' => $this->birthTime,
            'time_unknown' => $this->timeUnknown,
            'time_accuracy' => $this->timeAccuracy,
            'birth_place' => $this->birthPlace,
            'country_code' => $this->countryCode,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'timezone' => $this->timezone,
            'utc_datetime' => $this->utcInstant()->toIso8601String(),
            'warnings' => $this->warnings(),
        ];
    }
}
