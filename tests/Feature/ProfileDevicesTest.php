<?php

use App\Models\User;
use App\Modules\Identity\Models\UserAddress;
use App\Modules\Platform\Models\Country;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('api profile read and update including profile fields and locale', function () {
    $country = Country::factory()->create();
    $user = User::factory()->withRole('customer')->create(['locale' => 'en']);
    $token = $user->createToken('test')->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/profile')->assertOk()
        ->assertJsonPath('data.profile.email', $user->email)
        ->assertJsonPath('data.consents.0.consent_type', 'terms');

    $this->withToken($token)->putJson('/api/v1/profile', [
        'name' => 'New Name',
        'phone' => '+9779811111111',
        'locale' => 'ne',
        'timezone' => 'Asia/Kathmandu',
        'country_id' => $country->id,
        'first_name' => 'New',
        'bio' => 'Namaste',
    ])->assertOk()
        ->assertJsonPath('data.profile.name', 'New Name')
        ->assertJsonPath('data.profile.locale', 'ne')
        ->assertJsonPath('data.profile.profile.country_id', $country->id)
        ->assertJsonPath('data.profile.profile.timezone', 'Asia/Kathmandu');

    expect($user->fresh()->phone)->toBe('+9779811111111');
});

test('addresses crud with default handling and ownership protection', function () {
    $user = User::factory()->withRole('customer')->create();
    $other = User::factory()->withRole('customer')->create();
    $token = $user->createToken('test')->plainTextToken;
    $otherAddress = UserAddress::factory()->create(['user_id' => $other->id]);

    $first = $this->withToken($token)->postJson('/api/v1/profile/addresses', [
        'line1' => 'Thamel', 'city' => 'Kathmandu', 'type' => 'home',
    ])->assertCreated()->assertJsonPath('data.address.is_default', true);

    $second = $this->withToken($token)->postJson('/api/v1/profile/addresses', [
        'line1' => 'Pokhara Lakeside', 'city' => 'Pokhara', 'is_default' => true,
    ])->assertCreated()->assertJsonPath('data.address.is_default', true);

    expect(UserAddress::find($first->json('data.address.id'))->is_default)->toBeFalse();

    $this->withToken($token)->putJson(
        '/api/v1/profile/addresses/'.$second->json('data.address.id'),
        ['city' => 'Pokhara City'],
    )->assertOk()->assertJsonPath('data.address.city', 'Pokhara City');

    // Another user's address: 403 on update and delete.
    $this->withToken($token)->putJson('/api/v1/profile/addresses/'.$otherAddress->id, ['city' => 'X'])
        ->assertForbidden();
    $this->withToken($token)->deleteJson('/api/v1/profile/addresses/'.$otherAddress->id)
        ->assertForbidden();

    // Deleting the default promotes the remaining address.
    $this->withToken($token)->deleteJson('/api/v1/profile/addresses/'.$second->json('data.address.id'))
        ->assertOk();
    expect(UserAddress::find($first->json('data.address.id'))->is_default)->toBeTrue();
});

test('consents, change password and avatar upload via api', function () {
    Storage::fake('public');
    $user = User::factory()->withRole('customer')->create(['password' => 'password123']);
    $token = $user->createToken('test')->plainTextToken;

    $this->withToken($token)->putJson('/api/v1/profile/consents', [
        'consents' => ['marketing' => true, 'terms' => true],
    ])->assertOk();
    $consents = collect($this->withToken($token)->getJson('/api/v1/profile/consents')
        ->json('data.consents'))->keyBy('consent_type');
    expect($consents['marketing']['granted'])->toBeTrue()
        ->and($consents['privacy']['granted'])->toBeFalse();

    $this->withToken($token)->putJson('/api/v1/profile/password', [
        'current_password' => 'wrong-password',
        'password' => 'new-password-1', 'password_confirmation' => 'new-password-1',
    ])->assertUnprocessable();

    $this->withToken($token)->putJson('/api/v1/profile/password', [
        'current_password' => 'password123',
        'password' => 'new-password-1', 'password_confirmation' => 'new-password-1',
    ])->assertOk();

    $this->withToken($token)->postJson('/api/v1/profile/avatar', [
        'avatar' => UploadedFile::fake()->image('avatar.png', 64, 64),
    ])->assertOk()->assertJsonStructure(['data' => ['profile' => ['avatar_url']]]);
    Storage::disk('public')->assertExists($user->fresh()->avatar_path);

    $this->withToken($token)->postJson('/api/v1/profile/avatar', [
        'avatar' => UploadedFile::fake()->create('evil.php', 10, 'application/x-php'),
    ])->assertUnprocessable();
});

test('web profile page props and update', function () {
    $user = User::factory()->withRole('customer')->create();

    $this->actingAs($user)->get('/profile')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Profile/Show')
            ->where('profile.email', $user->email)
            ->has('addresses')->has('consents')->has('countries'));

    $this->actingAs($user)->put('/profile', ['name' => 'Web Name'])
        ->assertSessionHas('success');
    expect($user->fresh()->name)->toBe('Web Name');
});

test('devices are recorded, listed, revoked and logout-others works via api', function () {
    $user = User::factory()->withRole('customer')->create([
        'email' => 'dev@example.com', 'password' => 'password123',
    ]);

    $login1 = $this->postJson('/api/v1/auth/login', [
        'email' => 'dev@example.com', 'password' => 'password123', 'device_name' => 'phone-1',
    ])->assertOk();
    $login2 = $this->postJson('/api/v1/auth/login', [
        'email' => 'dev@example.com', 'password' => 'password123', 'device_name' => 'phone-2',
    ])->assertOk();

    $token1 = $login1->json('data.token');
    $token2 = $login2->json('data.token');

    $this->app['auth']->forgetGuards();
    $list = $this->withToken($token1)->getJson('/api/v1/auth/devices')->assertOk();
    expect($list->json('data.devices'))->toHaveCount(2)
        ->and(collect($list->json('data.devices'))->firstWhere('is_current', true)['device_name'])
        ->toBe('phone-1')
        ->and($list->json('data.tokens'))->toHaveCount(2);

    // Revoke the other device: its token stops working.
    $otherDevice = collect($list->json('data.devices'))->firstWhere('is_current', false);
    $this->withToken($token1)->deleteJson('/api/v1/auth/devices/'.$otherDevice['id'])->assertOk();
    $this->app['auth']->forgetGuards();
    $this->withToken($token2)->getJson('/api/v1/auth/me')->assertUnauthorized();

    // Logout other devices requires the password.
    $login3 = $this->postJson('/api/v1/auth/login', [
        'email' => 'dev@example.com', 'password' => 'password123', 'device_name' => 'phone-3',
    ])->assertOk();
    $this->withToken($token1)->postJson('/api/v1/auth/logout-other-devices', [
        'password' => 'wrong-password',
    ])->assertUnprocessable();
    $this->withToken($token1)->postJson('/api/v1/auth/logout-other-devices', [
        'password' => 'password123',
    ])->assertOk();
    $this->app['auth']->forgetGuards();
    $this->withToken($login3->json('data.token'))->getJson('/api/v1/auth/me')->assertUnauthorized();
    $this->withToken($token1)->getJson('/api/v1/auth/me')->assertOk();
});

test('web devices page, revoke ownership and logout others', function () {
    $user = User::factory()->withRole('customer')->create([
        'email' => 'webdev@example.com', 'password' => 'password123',
    ]);
    $other = User::factory()->withRole('customer')->create();
    $otherDevice = $other->devices()->create(['device_name' => 'other', 'last_seen_at' => now()]);

    $this->post('/login', ['email' => 'webdev@example.com', 'password' => 'password123'])
        ->assertRedirect('/dashboard');
    expect($user->devices()->count())->toBe(1);

    $this->get('/profile/devices')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Profile/Devices')
            ->has('devices', 1)
            ->where('devices.0.is_current', true));

    $this->delete('/profile/devices/'.$otherDevice->id)->assertForbidden();

    $apiDevice = $user->devices()->create([
        'device_name' => 'api-phone',
        'sanctum_token_id' => $user->createToken('api-phone')->accessToken->id,
        'last_seen_at' => now(),
    ]);
    $this->post('/profile/devices/logout-others', ['password' => 'password123'])
        ->assertSessionHas('success');
    expect($apiDevice->fresh()->revoked_at)->not->toBeNull()
        ->and($user->devices()->active()->count())->toBe(1);
});
