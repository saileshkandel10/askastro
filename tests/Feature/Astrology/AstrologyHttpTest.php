<?php

use App\Models\User;
use App\Modules\Astrology\Models\AstrologyCalculationLog;
use App\Modules\Astrology\Models\HoroscopeContent;
use App\Modules\Finance\Models\JournalEntry;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Settings\Services\SettingsService;
use Database\Seeders\AstrologySeeder;
use Database\Seeders\FinanceSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed([FinanceSeeder::class, AstrologySeeder::class]);
});

function astroUser(string $role = 'customer'): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function profilePayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Self',
        'gender' => 'female',
        'birth_date' => '1995-08-20',
        'birth_time' => '05:45',
        'time_unknown' => false,
        'time_accuracy' => 'exact',
        'birth_place' => 'Pokhara',
        'country_code' => 'NP',
        'latitude' => 28.2096,
        'longitude' => 83.9856,
        'timezone' => 'Asia/Kathmandu',
    ], $overrides);
}

test('customer manages multiple birth profiles via web and api, own only', function () {
    $user = astroUser();
    $other = astroUser();

    $this->actingAs($user)->post('/birth-profiles', profilePayload())->assertRedirect();
    $this->actingAs($user)->post('/birth-profiles', profilePayload(['name' => 'Mother', 'birth_time' => null, 'time_unknown' => true]))
        ->assertRedirect();
    expect($user->birthProfiles()->count())->toBe(2)
        ->and($user->birthProfiles()->where('name', 'Mother')->first()->time_unknown)->toBeTrue();

    $profile = $user->birthProfiles()->first();
    // Another customer cannot touch it.
    $this->actingAs($other)->put("/birth-profiles/{$profile->id}", profilePayload(['name' => 'Hacked']))
        ->assertForbidden();
    $this->actingAs($other)->delete("/birth-profiles/{$profile->id}")->assertForbidden();

    // API parity (fresh guards so the web session user cannot leak in).
    $this->app['auth']->forgetGuards();
    $token = $user->createToken('test')->plainTextToken;
    $this->withToken($token)->getJson('/api/v1/birth-profiles')
        ->assertOk()->assertJsonCount(2, 'data');
    $this->withToken($token)->postJson('/api/v1/birth-profiles', profilePayload(['name' => 'Father']))
        ->assertCreated()->assertJsonPath('data.name', 'Father');
    // Invalid coordinates rejected.
    $this->withToken($token)->postJson('/api/v1/birth-profiles', profilePayload(['latitude' => 123]))
        ->assertUnprocessable();
});

test('kundli generation saves a reproducible snapshot and pdf downloads', function () {
    $user = astroUser();
    $this->actingAs($user)->post('/birth-profiles', profilePayload());
    $profile = $user->birthProfiles()->first();

    $response = $this->actingAs($user)->post('/kundli', ['profile_id' => $profile->id, 'chart_style' => 'south']);
    $report = $user->astrologyReports()->first();
    $response->assertRedirect("/kundli/{$report->uuid}");
    expect($report->provider)->toBe('builtin')
        ->and($report->chart_style)->toBe('south')
        ->and($report->result['planets'])->toHaveCount(9)
        ->and($report->result['charts'])->toHaveKeys(['D1', 'D9'])
        ->and($report->price_paisa)->toBe(0);

    $this->actingAs($user)->get("/kundli/{$report->uuid}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Astrology/Kundli')->has('report.planets', 9));

    $pdf = $this->actingAs($user)->get("/kundli/{$report->uuid}/pdf?locale=ne");
    $pdf->assertOk();
    expect(str_starts_with($pdf->getContent(), '%PDF'))->toBeTrue();

    // Someone else cannot read the report.
    $this->actingAs(astroUser())->get("/kundli/{$report->uuid}")->assertNotFound();
});

test('matchmaking report has 8 categories totalling at most 36 and a pdf', function () {
    $user = astroUser();
    $this->actingAs($user)->post('/birth-profiles', profilePayload());
    $this->actingAs($user)->post('/birth-profiles', profilePayload(['name' => 'Partner', 'birth_date' => '1993-02-11', 'birth_time' => '22:10']));
    [$a, $b] = $user->birthProfiles()->orderBy('id')->get();

    $token = $user->createToken('test')->plainTextToken;
    $response = $this->withToken($token)->postJson('/api/v1/matchmaking', [
        'profile_a_id' => $a->id, 'profile_b_id' => $b->id,
    ])->assertCreated();
    $response->assertJsonCount(8, 'data.categories');
    expect($response->json('data.total'))->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual(36)
        ->and($response->json('data.mangal.summary_key'))->not->toBeNull();

    $uuid = $response->json('data.uuid');
    $pdf = $this->withToken($token)->get("/api/v1/matchmaking/{$uuid}/pdf");
    expect(str_starts_with($pdf->getContent(), '%PDF'))->toBeTrue();
});

test('paid kundli debits the wallet through the ledger; insufficient funds blocks', function () {
    $settings = app(SettingsService::class);
    $settings->set('astrology.kundli_price_paisa', 5000);
    $user = astroUser();
    $this->actingAs($user)->post('/birth-profiles', profilePayload());
    $profile = $user->birthProfiles()->first();
    $token = $user->createToken('test')->plainTextToken;

    // No balance yet.
    $this->withToken($token)->postJson('/api/v1/kundli', ['profile_id' => $profile->id])
        ->assertUnprocessable()->assertJsonPath('error.code', 'insufficient_balance');
    expect($user->astrologyReports()->count())->toBe(0);

    $wallets = app(WalletService::class);
    $wallet = $wallets->customerWallet($user);
    $wallets->adjust($wallet, 20000, 'seed', 'seed-astro-1');

    $this->withToken($token)->postJson('/api/v1/kundli', ['profile_id' => $profile->id])
        ->assertCreated()->assertJsonPath('data.price_paisa', 5000);
    expect($wallet->fresh()->available_paisa)->toBe(15000);
    $entry = JournalEntry::where('idempotency_key', 'like', 'astrology:kundli:%')->first();
    expect($entry)->not->toBeNull()
        ->and($entry->lines->sum('debit_paisa'))->toBe($entry->lines->sum('credit_paisa'));
});

test('unconfigured external provider fails honestly with 503 and logs; fallback only when admin allows', function () {
    $settings = app(SettingsService::class);
    $settings->set('astrology.provider', 'vedicastroapi');
    $settings->set('astrology.fallback_to_builtin', false);
    $user = astroUser();
    $this->actingAs($user)->post('/birth-profiles', profilePayload());
    $profile = $user->birthProfiles()->first();
    $token = $user->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson('/api/v1/kundli', ['profile_id' => $profile->id])
        ->assertStatus(503)->assertJsonPath('error.code', 'provider_not_configured');
    expect($user->astrologyReports()->count())->toBe(0)
        ->and(AstrologyCalculationLog::where('status', 'failure')->where('provider', 'vedicastroapi')->exists())->toBeTrue();

    $settings->set('astrology.fallback_to_builtin', true);
    $this->withToken($token)->postJson('/api/v1/kundli', ['profile_id' => $profile->id])
        ->assertCreated()->assertJsonPath('data.provider', 'builtin');
    expect(AstrologyCalculationLog::where('status', 'fallback')->exists())->toBeTrue();
});

test('public panchang, muhurat and editorial horoscope with honest empty state', function () {
    $this->get('/panchang?date=2024-01-01')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Astrology/Panchang')->has('panchang.tithi'));
    $this->getJson('/api/v1/panchang?date=2024-01-01')->assertOk()
        ->assertJsonPath('data.calculated', true);
    $this->getJson('/api/v1/muhurat?date=2024-01-01')->assertOk()
        ->assertJsonStructure(['data' => ['score', 'verdict_key', 'factors']]);

    // No editorial content seeded: honest empty state, labeled editorial.
    $this->getJson('/api/v1/horoscope/daily/aries')->assertOk()
        ->assertJsonPath('data.editorial', true)
        ->assertJsonPath('data.calculated', false)
        ->assertJsonPath('data.content', null);
    $this->get('/horoscope/daily/aries')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Astrology/Horoscope')->where('content', null));
    $this->get('/horoscope/daily/notasign')->assertNotFound();

    HoroscopeContent::create([
        'period' => 'daily', 'sign' => 'aries', 'locale' => 'en',
        'title' => 'Aries today', 'body' => 'Editorial body written by an admin.',
        'starts_on' => now()->subDay()->toDateString(),
        'ends_on' => now()->addDay()->toDateString(),
        'is_published' => true,
    ]);
    $this->getJson('/api/v1/horoscope/daily/aries')->assertOk()
        ->assertJsonPath('data.content.title', 'Aries today');
});

test('admin astrology panel is permission-guarded and settings persist encrypted key', function () {
    $customer = astroUser();
    $this->actingAs($customer)->get('/admin/astrology')->assertForbidden();

    $admin = astroUser('admin');
    $this->actingAs($admin)->get('/admin/astrology')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Astrology/Index')->has('settings')->has('usage'));

    $this->actingAs($admin)->put('/admin/astrology/settings', [
        'provider' => 'builtin',
        'ayanamsa' => 'kp',
        'chart_style' => 'south',
        'cache_ttl_minutes' => 60,
        'fallback_to_builtin' => true,
        'kundli_price_paisa' => 1000,
        'matchmaking_price_paisa' => 2000,
        'report_template' => 'detailed',
        'vedicastroapi_key' => 'secret-key-123',
        'vedicastroapi_base_url' => 'https://api.vedicastroapi.com/v3-json',
    ])->assertRedirect();

    $settings = app(SettingsService::class);
    expect($settings->get('astrology.ayanamsa'))->toBe('kp')
        ->and($settings->get('astrology.vedicastroapi_key'))->toBe('secret-key-123')
        ->and($settings->isEncrypted('astrology.vedicastroapi_key'))->toBeTrue()
        // Secret never appears in bulk settings exposure.
        ->and($settings->all())->not->toHaveKey('astrology.vedicastroapi_key');

    // API parity for admin settings + logs.
    $token = $admin->createToken('test')->plainTextToken;
    $this->withToken($token)->getJson('/api/v1/admin/astrology/settings')->assertOk()
        ->assertJsonPath('data.ayanamsa', 'kp')
        ->assertJsonPath('data.vedicastroapi_configured', true);
    $this->withToken($token)->getJson('/api/v1/admin/astrology/logs')->assertOk()
        ->assertJsonStructure(['data' => ['logs', 'usage']]);
});

test('content manager can manage editorial horoscope; customer cannot', function () {
    $manager = astroUser('content_manager');
    $payload = [
        'period' => 'weekly', 'sign' => 'leo', 'locale' => 'ne',
        'title' => 'सिंह साप्ताहिक', 'body' => 'सम्पादकीय सामग्री।',
        'starts_on' => now()->toDateString(),
        'ends_on' => now()->addDays(6)->toDateString(),
        'is_published' => true,
    ];
    $this->actingAs(astroUser())->post('/admin/horoscope', $payload)->assertForbidden();
    $this->actingAs($manager)->post('/admin/horoscope', $payload)->assertRedirect();
    expect(HoroscopeContent::count())->toBe(1);
});
