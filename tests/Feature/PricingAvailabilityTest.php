<?php

use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerPricing;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Astrologers\Models\PricingRule;
use App\Modules\Astrologers\Models\PricingSnapshot;
use App\Modules\Astrologers\Services\AvailabilityEngine;
use App\Modules\Astrologers\Services\PricingEngine;
use App\Modules\Astrologers\Services\ReservationService;
use App\Modules\Platform\Models\Country;
use Carbon\CarbonImmutable;
use Database\Seeders\MarketplaceSeeder;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(MarketplaceSeeder::class);
    $this->travelTo(CarbonImmutable::parse('2026-12-14 00:00:00', 'UTC')); // Monday
});

function pricingProfile(): AstrologerProfile
{
    $user = User::factory()->withRole('astrologer')->create();
    $profile = AstrologerProfile::factory()->approved()->create([
        'user_id' => $user->id, 'timezone' => 'Asia/Kathmandu',
    ]);
    $profile->schedule()->create([
        'slot_duration_minutes' => 30, 'buffer_minutes' => 0,
        'minimum_notice_minutes' => 0, 'max_advance_days' => 30,
    ]);

    return $profile;
}

test('pricing priority: promotional > astrologer > country > service > global', function () {
    $engine = app(PricingEngine::class);
    $profile = pricingProfile();
    $nepal = Country::firstOrCreate(['iso2' => 'NP'], ['name' => 'Nepal', 'is_active' => true]);

    // Seeded: global 2000, service chat 2000.
    expect($engine->resolve($profile, 'chat')['scope'])->toBe('service')
        ->and($engine->resolve($profile, 'chat')['rate_paisa'])->toBe(2000);

    PricingRule::create(['scope' => 'country', 'service' => 'chat', 'country_id' => $nepal->id, 'rate_paisa' => 1800]);
    expect($engine->resolve($profile, 'chat', $nepal->id)['scope'])->toBe('country')
        ->and($engine->resolve($profile, 'chat', $nepal->id)['rate_paisa'])->toBe(1800)
        // Without country context, country rule does not apply.
        ->and($engine->resolve($profile, 'chat')['rate_paisa'])->toBe(2000);

    AstrologerPricing::create(['astrologer_profile_id' => $profile->id, 'service' => 'chat', 'rate_paisa' => 2500]);
    expect($engine->resolve($profile, 'chat', $nepal->id)['scope'])->toBe('astrologer')
        ->and($engine->resolve($profile, 'chat', $nepal->id)['rate_paisa'])->toBe(2500);

    PricingRule::create(['scope' => 'astrologer', 'service' => 'chat', 'astrologer_profile_id' => $profile->id, 'rate_paisa' => 2600]);
    expect($engine->resolve($profile, 'chat', $nepal->id)['rate_paisa'])->toBe(2600);

    PricingRule::create([
        'scope' => 'promotional', 'service' => 'chat', 'rate_paisa' => 999,
        'starts_at' => now()->subDay(), 'ends_at' => now()->addDay(),
    ]);
    expect($engine->resolve($profile, 'chat', $nepal->id)['scope'])->toBe('promotional')
        ->and($engine->resolve($profile, 'chat', $nepal->id)['rate_paisa'])->toBe(999);

    // Expired promo does not apply.
    PricingRule::query()->where('scope', 'promotional')->first()->update(['ends_at' => now()->subHour()]); // model event clears the per-request rules memo (Phase 11)
    expect($engine->resolve($profile, 'chat', $nepal->id)['rate_paisa'])->toBe(2600);
});

test('pricing snapshot is immutable and freezes commission', function () {
    $engine = app(PricingEngine::class);
    $profile = pricingProfile();
    $snapshot = $engine->snapshot($profile, 'video');
    expect($snapshot->rate_paisa)->toBe(4000)
        ->and((float) $snapshot->commission_percent)->toBe(20.0)
        ->and($snapshot->resolved_scope)->toBe('service');

    expect(fn () => $snapshot->update(['rate_paisa' => 1]))
        ->toThrow(LogicException::class);
    expect(fn () => $snapshot->delete())->toThrow(LogicException::class);
    expect(PricingSnapshot::find($snapshot->id)->rate_paisa)->toBe(4000);
});

test('availability: weekly windows minus breaks, holidays and custom hours', function () {
    $engine = app(AvailabilityEngine::class);
    $profile = pricingProfile();
    // Monday 09:00-12:00 Kathmandu, break 10:00-10:30.
    $profile->availability()->create(['weekday' => 1, 'start_time' => '09:00', 'end_time' => '12:00', 'timezone' => 'Asia/Kathmandu']);
    $profile->availability()->create(['weekday' => 1, 'start_time' => '10:00', 'end_time' => '10:30', 'timezone' => 'Asia/Kathmandu', 'is_break' => true]);

    $slots = $engine->slots($profile, CarbonImmutable::parse('2026-12-14', 'UTC'), CarbonImmutable::parse('2026-12-15', 'UTC'), 'Asia/Kathmandu');
    $starts = array_column($slots, 'starts_at');
    expect($starts)->toContain('2026-12-14 09:00', '2026-12-14 09:30', '2026-12-14 10:30', '2026-12-14 11:30')
        ->not->toContain('2026-12-14 10:00');

    // Holiday removes the day.
    $profile->exceptions()->create(['date' => '2026-12-21', 'type' => 'holiday', 'timezone' => 'Asia/Kathmandu']);
    $slots = $engine->slots($profile, CarbonImmutable::parse('2026-12-21', 'UTC'), CarbonImmutable::parse('2026-12-22', 'UTC'), 'Asia/Kathmandu');
    expect($slots)->toBe([]);

    // Custom hours replace weekly windows.
    $profile->exceptions()->create([
        'date' => '2026-12-28', 'type' => 'custom',
        'start_time' => '18:00', 'end_time' => '19:00', 'timezone' => 'Asia/Kathmandu',
    ]);
    $slots = $engine->slots($profile, CarbonImmutable::parse('2026-12-28', 'UTC'), CarbonImmutable::parse('2026-12-29', 'UTC'), 'Asia/Kathmandu');
    expect(array_column($slots, 'starts_at'))->toBe(['2026-12-28 18:00', '2026-12-28 18:30']);
});

test('timezone conversion across Kathmandu, UTC and New York date boundary', function () {
    $engine = app(AvailabilityEngine::class);
    $profile = pricingProfile();
    // Monday 00:30-01:30 Kathmandu = Sunday 18:45-19:45 UTC = Sunday 13:45 EST.
    $profile->availability()->create(['weekday' => 1, 'start_time' => '00:30', 'end_time' => '01:30', 'timezone' => 'Asia/Kathmandu']);

    $slots = $engine->slots($profile, CarbonImmutable::parse('2026-12-20', 'UTC'), CarbonImmutable::parse('2026-12-22', 'UTC'), 'America/New_York');
    expect($slots)->not->toBeEmpty()
        ->and($slots[0]['starts_at_utc'])->toBe('2026-12-20T18:45:00+00:00')
        ->and($slots[0]['starts_at'])->toBe('2026-12-20 13:45')
        ->and($slots[0]['timezone'])->toBe('America/New_York');
});

test('reservation prevents double-booking and snapshots price', function () {
    $profile = pricingProfile();
    $profile->availability()->create(['weekday' => 1, 'start_time' => '09:00', 'end_time' => '12:00', 'timezone' => 'Asia/Kathmandu']);
    $customerA = User::factory()->withRole('customer')->create();
    $customerB = User::factory()->withRole('customer')->create();
    $service = app(ReservationService::class);
    // 2026-12-14 09:00 Kathmandu = 03:15 UTC.
    $startsAt = '2026-12-14T03:15:00Z';

    $reservation = $service->reserve($customerA, $profile, 'chat', $startsAt);
    expect($reservation->status)->toBe('confirmed')
        ->and($reservation->pricingSnapshot->rate_paisa)->toBe(2000);

    // Same slot for another customer: conflict.
    expect(fn () => $service->reserve($customerB, $profile, 'chat', $startsAt))
        ->toThrow(ValidationException::class);
    // Outside availability: rejected.
    expect(fn () => $service->reserve($customerB, $profile, 'chat', '2026-12-14T20:00:00Z'))
        ->toThrow(ValidationException::class);

    // Slot disappears from availability, reappears after cancellation.
    $engine = app(AvailabilityEngine::class);
    $slots = $engine->slots($profile, CarbonImmutable::parse('2026-12-14', 'UTC'), CarbonImmutable::parse('2026-12-15', 'UTC'), 'Asia/Kathmandu');
    expect(array_column($slots, 'starts_at'))->not->toContain('2026-12-14 09:00');

    $service->cancel($customerA, $reservation);
    $again = $service->reserve($customerB, $profile, 'chat', $startsAt);
    expect($again->status)->toBe('confirmed');
});

test('reservation API end-to-end with conflict response', function () {
    $profile = pricingProfile();
    $profile->availability()->create(['weekday' => 1, 'start_time' => '09:00', 'end_time' => '12:00', 'timezone' => 'Asia/Kathmandu']);
    $customer = User::factory()->withRole('customer')->create();
    $token = $customer->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson("/api/v1/astrologers/{$profile->slug}/reservations", [
        'service' => 'chat', 'starts_at' => '2026-12-14T03:15:00Z',
    ])->assertCreated()
        ->assertJsonPath('data.reservation.status', 'confirmed')
        ->assertJsonPath('data.reservation.pricing_snapshot.rate_paisa', 2000);

    $other = User::factory()->withRole('customer')->create();
    $otherToken = $other->createToken('test')->plainTextToken;
    $this->withToken($otherToken)->postJson("/api/v1/astrologers/{$profile->slug}/reservations", [
        'service' => 'chat', 'starts_at' => '2026-12-14T03:15:00Z',
    ])->assertUnprocessable();

    $this->withToken($token)->getJson('/api/v1/reservations')
        ->assertOk()->assertJsonPath('data.pagination.total', 1);
});
