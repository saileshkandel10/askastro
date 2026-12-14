<?php

use App\Models\User;
use App\Modules\Identity\Contracts\OtpProvider;
use App\Modules\Identity\Contracts\SocialProvider;
use App\Modules\Identity\Models\OtpChallenge;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia as Assert;

class FakeOtpProvider implements OtpProvider
{
    public ?string $lastCode = null;

    public ?string $lastPhone = null;

    public function send(string $phone, string $code, string $purpose, ?string $locale = null): void
    {
        $this->lastPhone = $phone;
        $this->lastCode = $code;
    }
}

class FakeSocialProvider implements SocialProvider
{
    public function __construct(private array $credentials = []) {}

    public function redirectUrl(): string
    {
        return 'https://provider.example/oauth?client='.$this->credentials['client_id'];
    }

    public function userFromCallback(Request $request): array
    {
        return [
            'provider_user_id' => 'google-123',
            'email' => 'social@example.com',
            'name' => 'Social User',
            'avatar' => null,
            'email_verified' => true,
            'access_token' => 'secret-token',
            'refresh_token' => null,
            'token_expires_at' => null,
        ];
    }
}

function bindFakeOtp(): FakeOtpProvider
{
    enableFlag('otp_login');
    app(SettingsService::class)->set('otp.enabled', true);
    $fake = new FakeOtpProvider;
    app()->instance(OtpProvider::class, $fake);

    return $fake;
}

test('otp endpoints return 503 when no provider is configured', function () {
    $this->postJson('/api/v1/auth/otp/request', ['phone' => '+9779800000000'])
        ->assertStatus(503)->assertJsonPath('error.code', 'feature_unavailable');
    $this->postJson('/api/v1/auth/otp/verify', ['phone' => '+9779800000000', 'code' => '123456'])
        ->assertStatus(503);
    $this->get('/login/otp')->assertStatus(503);
    $this->post('/login/otp/request', ['phone' => '+9779800000000'])->assertStatus(503);

    // Flag on but still no provider: still 503, never a fake code.
    enableFlag('otp_login');
    app(SettingsService::class)->set('otp.enabled', true);
    $this->postJson('/api/v1/auth/otp/request', ['phone' => '+9779800000000'])
        ->assertStatus(503);
    expect(OtpChallenge::count())->toBe(0);
});

test('otp full flow with a fake provider logs the user in and never returns the code', function () {
    $fake = bindFakeOtp();
    $user = User::factory()->withRole('customer')->create(['phone' => '+9779800000001']);

    $response = $this->postJson('/api/v1/auth/otp/request', ['phone' => '+9779800000001'])
        ->assertOk();
    expect($fake->lastCode)->toBeString()->toHaveLength(6)
        ->and($response->getContent())->not->toContain($fake->lastCode);

    // Resend cooldown.
    $this->postJson('/api/v1/auth/otp/request', ['phone' => '+9779800000001'])
        ->assertUnprocessable();

    // Wrong code counts an attempt.
    $wrong = $fake->lastCode === '000000' ? '111111' : '000000';
    $this->postJson('/api/v1/auth/otp/verify', ['phone' => '+9779800000001', 'code' => $wrong])
        ->assertUnprocessable();
    expect(OtpChallenge::latest('id')->first()->attempts)->toBe(1);

    // Purpose mismatch fails.
    $this->postJson('/api/v1/auth/otp/verify', [
        'phone' => '+9779800000001', 'code' => $fake->lastCode, 'purpose' => 'registration',
    ])->assertUnprocessable();

    $login = $this->postJson('/api/v1/auth/otp/verify', [
        'phone' => '+9779800000001', 'code' => $fake->lastCode,
    ])->assertOk()->assertJsonPath('data.user.id', $user->id);

    $this->withToken($login->json('data.token'))->getJson('/api/v1/auth/me')->assertOk();
    expect($user->fresh()->last_login_at)->not->toBeNull()
        ->and($user->devices()->count())->toBe(1);
});

test('otp codes expire and attempts are capped', function () {
    $fake = bindFakeOtp();
    User::factory()->withRole('customer')->create(['phone' => '+9779800000002']);

    $this->postJson('/api/v1/auth/otp/request', ['phone' => '+9779800000002'])->assertOk();
    $code = $fake->lastCode;

    $this->travel(6)->minutes();
    $this->postJson('/api/v1/auth/otp/verify', ['phone' => '+9779800000002', 'code' => $code])
        ->assertUnprocessable();
    $this->travelBack();

    // New code after cooldown; exhaust attempts.
    $this->travel(61)->seconds();
    $this->postJson('/api/v1/auth/otp/request', ['phone' => '+9779800000002'])->assertOk();
    $wrong = $fake->lastCode === '000000' ? '111111' : '000000';
    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/v1/auth/otp/verify', ['phone' => '+9779800000002', 'code' => $wrong])
            ->assertUnprocessable();
    }
    // Even the correct code is now refused.
    $this->postJson('/api/v1/auth/otp/verify', ['phone' => '+9779800000002', 'code' => $fake->lastCode])
        ->assertUnprocessable();
});

test('social login is unavailable and shows no buttons when unconfigured', function () {
    $this->get('/auth/social/google/redirect')->assertStatus(503);
    $this->get('/auth/social/google/callback')->assertStatus(503);
    $this->get('/auth/social/unknown/redirect')->assertStatus(503);

    $this->get('/login')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Auth/Login')
            ->where('socialProviders', [])
            ->where('features.otp_login_available', false));
});

test('social login works end to end once adapter and credentials are configured', function () {
    enableFlag('social_login');
    config([
        'askastro.social.providers.google.adapter' => FakeSocialProvider::class,
        'services.google.client_id' => 'test-client',
        'services.google.client_secret' => 'test-secret',
    ]);

    $this->get('/login')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('socialProviders', ['google']));

    $this->get('/auth/social/google/redirect')
        ->assertRedirect('https://provider.example/oauth?client=test-client');
    // Facebook remains unconfigured.
    $this->get('/auth/social/facebook/redirect')->assertStatus(503);

    $this->get('/auth/social/google/callback')->assertRedirect('/dashboard');
    $this->assertAuthenticated();

    $user = User::where('email', 'social@example.com')->firstOrFail();
    expect($user->hasRole('customer'))->toBeTrue()
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->socialAccounts()->where('provider', 'google')->exists())->toBeTrue()
        ->and($user->socialAccounts()->first()->access_token)->toBe('secret-token');
});
