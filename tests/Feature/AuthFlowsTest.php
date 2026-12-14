<?php

use App\Models\User;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Notifications\Notifications\ResetPasswordNotification;
use App\Modules\Notifications\Notifications\VerifyEmailNotification;
use App\Modules\Notifications\Notifications\WelcomeNotification;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

test('registration can be disabled by setting on web and api', function () {
    app(SettingsService::class)->set('registration.enabled', false);

    $this->get('/register')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Auth/Register')
            ->where('registrationEnabled', false)
            ->where('platformSettings.registration_enabled', false));

    $this->post('/register', [
        'name' => 'Sita', 'email' => 'sita@example.com',
        'password' => 'password123', 'password_confirmation' => 'password123',
        'terms' => true,
    ])->assertRedirect('/register')->assertSessionHas('error');
    $this->assertGuest();
    expect(User::where('email', 'sita@example.com')->exists())->toBeFalse();

    $this->postJson('/api/v1/auth/register', [
        'name' => 'Sita', 'email' => 'sita@example.com',
        'password' => 'password123', 'password_confirmation' => 'password123',
    ])->assertForbidden()->assertJsonPath('error.code', 'registration_disabled');
});

test('web registration requires terms and records consent, welcome and verification', function () {
    Notification::fake();

    $this->post('/register', [
        'name' => 'Sita', 'email' => 'sita@example.com',
        'password' => 'password123', 'password_confirmation' => 'password123',
    ])->assertSessionHasErrors('terms');

    $this->post('/register', [
        'name' => 'Sita', 'email' => 'sita@example.com',
        'password' => 'password123', 'password_confirmation' => 'password123',
        'terms' => true,
    ])->assertRedirect('/dashboard');

    $user = User::where('email', 'sita@example.com')->firstOrFail();
    expect($user->consents()->where('granted', true)->pluck('consent_type')->sort()->values()->all())
        ->toBe(['privacy', 'terms'])
        ->and($user->last_login_at)->not->toBeNull()
        ->and($user->devices()->count())->toBe(1);

    Notification::assertSentTo($user, WelcomeNotification::class);
    Notification::assertSentTo($user, VerifyEmailNotification::class);
});

test('welcome notification is stored in the database channel', function () {
    $this->postJson('/api/v1/auth/register', [
        'name' => 'Gita', 'email' => 'gita@example.com',
        'password' => 'password123', 'password_confirmation' => 'password123',
        'terms' => true,
    ])->assertCreated();

    $user = User::where('email', 'gita@example.com')->firstOrFail();
    expect($user->notifications()->count())->toBe(1)
        ->and($user->notifications()->first()->data['key'])->toBe('welcome')
        ->and($user->devices()->whereNotNull('sanctum_token_id')->count())->toBe(1);
});

test('suspended and deactivated users cannot log in on web or api', function () {
    foreach ([UserStatus::Suspended, UserStatus::Deactivated] as $status) {
        $user = User::factory()->withRole('customer')->create([
            'email' => $status->value.'@example.com',
            'password' => 'password123',
            'status' => $status,
        ]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password123'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password123'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed');
    }
});

test('login redirects by role and updates last_login_at', function () {
    $cases = [
        'admin' => '/admin',
        'super_admin' => '/admin',
        'finance_manager' => '/admin',
        'astrologer' => '/astrologer/dashboard',
        'customer' => '/dashboard',
    ];

    foreach ($cases as $role => $target) {
        $user = User::factory()->withRole($role)->create([
            'email' => $role.'@example.com', 'password' => 'password123',
        ]);
        $this->post('/login', ['email' => $user->email, 'password' => 'password123'])
            ->assertRedirect($target);
        expect($user->fresh()->last_login_at)->not->toBeNull();
        $this->post('/logout');
    }
});

test('forgot and reset password work on web with a real token', function () {
    Notification::fake();
    $user = User::factory()->withRole('customer')->create([
        'email' => 'ram@example.com', 'password' => 'old-password-1',
    ]);

    $this->get('/forgot-password')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Auth/ForgotPassword'));

    $this->post('/forgot-password', ['email' => 'ram@example.com'])
        ->assertSessionHas('success');

    $token = null;
    Notification::assertSentTo($user, ResetPasswordNotification::class,
        function ($notification) use (&$token) {
            $token = $notification->token;

            return true;
        });
    expect($token)->toBeString()->not->toBeEmpty();

    $this->get("/reset-password/{$token}?email=ram@example.com")->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Auth/ResetPassword')
            ->where('email', 'ram@example.com'));

    $this->post('/reset-password', [
        'token' => $token, 'email' => 'ram@example.com',
        'password' => 'new-password-1', 'password_confirmation' => 'new-password-1',
    ])->assertRedirect('/login');

    $this->post('/login', ['email' => 'ram@example.com', 'password' => 'new-password-1'])
        ->assertRedirect('/dashboard');
});

test('forgot and reset password work via api and reject bad tokens', function () {
    Notification::fake();
    $user = User::factory()->withRole('customer')->create([
        'email' => 'api@example.com', 'password' => 'old-password-1',
    ]);

    // Unknown email: same success envelope (no enumeration).
    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com'])
        ->assertOk()->assertJsonPath('success', true);

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'api@example.com'])
        ->assertOk();

    $token = null;
    Notification::assertSentTo($user, ResetPasswordNotification::class,
        function ($notification) use (&$token) {
            $token = $notification->token;

            return true;
        });

    $this->postJson('/api/v1/auth/reset-password', [
        'token' => 'invalid-token', 'email' => 'api@example.com',
        'password' => 'new-password-1', 'password_confirmation' => 'new-password-1',
    ])->assertUnprocessable();

    $this->postJson('/api/v1/auth/reset-password', [
        'token' => $token, 'email' => 'api@example.com',
        'password' => 'new-password-1', 'password_confirmation' => 'new-password-1',
    ])->assertOk();

    $this->postJson('/api/v1/auth/login', [
        'email' => 'api@example.com', 'password' => 'new-password-1',
    ])->assertOk()->assertJsonStructure(['data' => ['token']]);
});

test('email verification signed link verifies and tampered links fail', function () {
    $user = User::factory()->unverified()->withRole('customer')->create();

    $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
        'id' => $user->id, 'hash' => sha1($user->email),
    ]);

    $this->get($url)->assertRedirect('/login');
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();

    $other = User::factory()->unverified()->withRole('customer')->create();
    $bad = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
        'id' => $other->id, 'hash' => sha1('wrong@example.com'),
    ]);
    $this->get($bad)->assertForbidden();
    expect($other->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('email verification is enforced only when the flag is on', function () {
    $user = User::factory()->unverified()->withRole('customer')->create();

    // Flag off (default): unverified users are unaffected.
    $this->actingAs($user)->get('/dashboard')->assertOk();
    $token = $user->createToken('test')->plainTextToken;
    $this->withToken($token)->getJson('/api/v1/profile')->assertOk();

    enableFlag('email_verification_required');

    $this->actingAs($user)->get('/dashboard')->assertRedirect('/email/verify');
    $this->actingAs($user)->get('/email/verify')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Auth/VerifyEmail'));

    $this->app['auth']->forgetGuards();
    $this->withToken($token)->getJson('/api/v1/profile')
        ->assertForbidden()->assertJsonPath('error.code', 'email_unverified');
    $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();
});

test('verification resend is throttled', function () {
    Notification::fake();
    $user = User::factory()->unverified()->withRole('customer')->create();

    for ($i = 0; $i < 6; $i++) {
        $this->actingAs($user)->post('/email/verification-notification')
            ->assertSessionHas('success');
    }
    $this->actingAs($user)->post('/email/verification-notification')
        ->assertTooManyRequests();
});
