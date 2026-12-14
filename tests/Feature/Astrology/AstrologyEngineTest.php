<?php

use App\Modules\Astrology\Astronomy\AstroMath;
use App\Modules\Astrology\Astronomy\Ayanamsa;
use App\Modules\Astrology\Astronomy\Ephemeris;
use App\Modules\Astrology\Providers\BuiltinAstrologyProvider;
use App\Modules\Astrology\Services\AshtakootaMatcher;
use App\Modules\Astrology\Services\ChartCalculator;
use App\Modules\Astrology\Services\DashaCalculator;
use App\Modules\Astrology\Services\PanchangCalculator;
use App\Modules\Astrology\Support\BirthInput;
use App\Modules\Astrology\Support\Vedic;
use Carbon\CarbonImmutable;

function birthInput(array $overrides = []): BirthInput
{
    return BirthInput::fromArray(array_merge([
        'name' => 'Test Person',
        'birth_date' => '1990-05-15',
        'birth_time' => '06:30',
        'birth_place' => 'Kathmandu',
        'country_code' => 'NP',
        'latitude' => 27.7172,
        'longitude' => 85.3240,
        'timezone' => 'Asia/Kathmandu',
    ], $overrides));
}

test('sun longitude matches Meeus reference example', function () {
    // Meeus example 25.a: 1992-10-13 00:00 TD, apparent longitude 199.9089°.
    $jd = AstroMath::julianDay(CarbonImmutable::parse('1992-10-13 00:00 UTC')->timestamp);
    expect(abs(AstroMath::angleDiff(Ephemeris::sunLongitude($jd), 199.9089)))->toBeLessThan(0.05);
});

test('moon longitude matches Meeus reference example within truncated-series accuracy', function () {
    // Meeus example 47.a: 1992-04-12 00:00 TD, longitude 133.1673°.
    $jd = AstroMath::julianDay(CarbonImmutable::parse('1992-04-12 00:00 UTC')->timestamp);
    expect(abs(AstroMath::angleDiff(Ephemeris::moonLongitude($jd), 133.1673)))->toBeLessThan(0.15);
});

test('lahiri ayanamsa is about 24.2 degrees in 2024 and configurable', function () {
    $jd = AstroMath::julianDay(CarbonImmutable::parse('2024-01-01 00:00 UTC')->timestamp);
    expect(Ayanamsa::degrees('lahiri', $jd))->toBeGreaterThan(24.15)->toBeLessThan(24.22)
        ->and(Ayanamsa::degrees('raman', $jd))->toBeLessThan(Ayanamsa::degrees('lahiri', $jd))
        ->and(Ayanamsa::degrees('fagan_bradley', $jd))->toBeGreaterThan(Ayanamsa::degrees('lahiri', $jd));
});

test('nakshatra and pada boundaries', function () {
    expect(Vedic::nakshatraOf(0.0))->toMatchArray(['index' => 0, 'name' => 'Ashwini', 'lord' => 'ketu', 'pada' => 1])
        ->and(Vedic::nakshatraOf(13.4)['name'])->toBe('Bharani')
        ->and(Vedic::nakshatraOf(359.9)['name'])->toBe('Revati')
        ->and(Vedic::nakshatraOf(10.0)['pada'])->toBe(4);
});

test('ascendant near sunrise is close to the sun sign', function () {
    $provider = app(BuiltinAstrologyProvider::class);
    $input = birthInput(['birth_date' => '2024-03-20', 'birth_time' => '06:15']);
    $ascendant = $provider->getAscendant($input);
    $sun = collect($provider->getPlanetPositions($input))->firstWhere('key', 'sun');
    expect(abs(AstroMath::angleDiff($ascendant['longitude'], $sun['longitude'])))->toBeLessThan(20.0);
});

test('divisional chart rules D2 D9 D30', function () {
    $charts = app(ChartCalculator::class);
    expect($charts->divisionalSign('D9', 0.0))->toBe(0)          // Aries 0 -> Aries
        ->and($charts->divisionalSign('D9', 35.0))->toBe(10)     // Taurus 5 -> Aquarius
        ->and($charts->divisionalSign('D2', 10.0))->toBe(4)      // Aries 10 -> Leo hora
        ->and($charts->divisionalSign('D2', 20.0))->toBe(3)      // Aries 20 -> Cancer hora
        ->and($charts->divisionalSign('D2', 40.0))->toBe(3)      // Taurus 10 -> Cancer hora
        ->and($charts->divisionalSign('D30', 3.0))->toBe(0)      // Aries 3 -> Mars/Aries
        ->and($charts->divisionalSign('D30', 7.0))->toBe(10)     // Aries 7 -> Saturn/Aquarius
        ->and($charts->divisionalSign('D30', 33.0))->toBe(1);    // Taurus 3 -> Venus/Taurus
});

test('vimshottari dasha sequence, balance and sub-period sums', function () {
    $dasha = app(DashaCalculator::class)->vimshottari(
        0.0, // Moon at 0° Aries: Ashwini start, full Ketu balance
        CarbonImmutable::parse('1990-01-01 00:00 UTC'),
        CarbonImmutable::parse('1990-03-01 00:00 UTC'),
    );
    expect($dasha['birth_lord'])->toBe('ketu')
        ->and($dasha['balance_years_at_birth'])->toBeGreaterThan(6.99)
        ->and(collect($dasha['periods'])->take(3)->pluck('lord')->all())->toBe(['ketu', 'venus', 'sun'])
        ->and($dasha['current']['mahadasha'])->toBe('ketu')
        ->and($dasha['current']['antardasha'])->toBe('ketu');

    $first = $dasha['periods'][0];
    $antarYears = collect($first['antardashas'])->sum(
        fn (array $a) => CarbonImmutable::parse($a['start'])->diffInDays(CarbonImmutable::parse($a['end'])) / 365.25
    );
    expect(abs($antarYears - 7.0))->toBeLessThan(0.05);

    // Half-way through Ashwini leaves half of Ketu's 7 years.
    $half = app(DashaCalculator::class)->vimshottari(
        360 / 54, CarbonImmutable::parse('1990-01-01 UTC'), CarbonImmutable::parse('1990-06-01 UTC'),
    );
    expect(abs($half['balance_years_at_birth'] - 3.5))->toBeLessThan(0.01);
});

test('ashtakoota categories, bounds and known same-moon score', function () {
    $match = app(AshtakootaMatcher::class)->match(
        ['sign' => 0, 'nakshatra_index' => 0],
        ['sign' => 0, 'nakshatra_index' => 0],
    );
    expect($match['categories'])->toHaveCount(8)
        ->and(array_sum(array_column($match['categories'], 'max')))->toBe(36.0)
        ->and($match['total'])->toBe(24.0) // 1+2+0+3+5+6+7+0
        ->and($match['total'])->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual(36);
});

test('panchang elements and Kathmandu sunrise sanity', function () {
    $panchang = app(PanchangCalculator::class)->panchang('2024-01-01', 27.7172, 85.3240, 'Asia/Kathmandu');
    $sunrise = CarbonImmutable::parse($panchang['sunrise']);
    $sunset = CarbonImmutable::parse($panchang['sunset']);
    expect($panchang['tithi']['index'])->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(30)
        ->and($panchang['nakshatra']['name'])->not->toBeEmpty()
        ->and($panchang['choghadiya']['day'])->toHaveCount(8)
        ->and($panchang['rahu_kaal']['start'])->not->toBeNull()
        ->and($sunrise->format('H:i'))->toBeGreaterThan('06:30')->toBeLessThan('07:15')
        ->and($sunset->format('H:i'))->toBeGreaterThan('17:00')->toBeLessThan('17:45');
});

test('historical date and leap day calculations work', function () {
    $provider = app(BuiltinAstrologyProvider::class);
    $historical = $provider->generateKundli(birthInput(['birth_date' => '1850-06-15', 'birth_time' => '10:00']));
    expect($historical['planets'])->toHaveCount(9)
        ->and($historical['charts'])->toHaveKeys(['D1', 'D9', 'D60']);

    $leap = birthInput(['birth_date' => '2000-02-29', 'birth_time' => '23:59']);
    expect($leap->utcInstant()->format('Y-m-d'))->toBe('2000-02-29');
});

test('timezone conversion handles DST correctly', function () {
    $winter = birthInput(['birth_date' => '2024-01-15', 'birth_time' => '12:00', 'timezone' => 'America/New_York', 'latitude' => 40.7128, 'longitude' => -74.006]);
    $summer = birthInput(['birth_date' => '2024-07-15', 'birth_time' => '12:00', 'timezone' => 'America/New_York', 'latitude' => 40.7128, 'longitude' => -74.006]);
    expect($winter->utcInstant()->format('H:i'))->toBe('17:00')  // EST UTC-5
        ->and($summer->utcInstant()->format('H:i'))->toBe('16:00'); // EDT UTC-4
});

test('coordinate validation rejects out-of-range latitude and longitude', function () {
    expect(fn () => birthInput(['latitude' => 91]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => birthInput(['longitude' => -181]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => birthInput(['timezone' => 'Not/AZone']))->toThrow(InvalidArgumentException::class);
});

test('unknown birth time uses noon convention with explicit warnings', function () {
    $provider = app(BuiltinAstrologyProvider::class);
    $input = birthInput(['birth_time' => null, 'time_unknown' => true]);
    $kundli = $provider->generateKundli($input);
    expect($input->localInstant()->format('H:i'))->toBe('12:00')
        ->and($kundli['birth']['warnings'])->toContain('app.astrology.warnings.time_unknown')
        ->and($kundli['ascendant']['reliable'])->toBeFalse()
        ->and($kundli['methodology']['unknown_time_convention'])->toBe('local_noon');
});

test('same input produces identical planetary results (reproducibility)', function () {
    $provider = app(BuiltinAstrologyProvider::class);
    $a = $provider->generateKundli(birthInput());
    $b = $provider->generateKundli(birthInput());
    expect($a['planets'])->toBe($b['planets'])
        ->and($a['charts'])->toBe($b['charts'])
        ->and($a['ascendant'])->toBe($b['ascendant'])
        ->and(birthInput()->hash('lahiri'))->toBe(birthInput()->hash('lahiri'));
});

test('retrograde flags: sun and moon never, rahu always', function () {
    $planets = collect(app(BuiltinAstrologyProvider::class)->getPlanetPositions(birthInput()))->keyBy('key');
    expect($planets['sun']['retrograde'])->toBeFalse()
        ->and($planets['moon']['retrograde'])->toBeFalse()
        ->and($planets['rahu']['retrograde'])->toBeTrue()
        ->and($planets['ketu']['retrograde'])->toBeTrue();
});
