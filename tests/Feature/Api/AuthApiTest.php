<?php

use App\Models\User;

test('health endpoint reports ok with the success envelope', function () {
    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.status', 'ok')
        ->assertJsonPath('data.database', 'ok')
        ->assertJsonPath('data.version', 'v1');
});

test('api registration issues a Sanctum token and assigns the customer role', function () {
    $response = $this->postJson('/api/v1/auth/register', [
        'name' => 'Gita Karki',
        'email' => 'gita@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'locale' => 'hi',
    ]);

    $response->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.user.email', 'gita@example.com')
        ->assertJsonPath('data.user.roles', ['customer'])
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonStructure(['data' => ['token']]);

    $token = $response->json('data.token');

    $this->withToken($token)->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.user.email', 'gita@example.com')
        ->assertJsonPath('data.user.locale', 'hi');
});

test('api login, me and logout revokes the token', function () {
    User::factory()->withRole('customer')->create([
        'email' => 'hari@example.com',
        'password' => 'password123',
    ]);

    $login = $this->postJson('/api/v1/auth/login', [
        'email' => 'hari@example.com',
        'password' => 'password123',
        'device_name' => 'flutter-test',
    ])->assertOk();

    $token = $login->json('data.token');
    expect($token)->toBeString()->not->toBeEmpty();

    $this->withToken($token)->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.user.email', 'hari@example.com');

    $this->withToken($token)->postJson('/api/v1/auth/logout')
        ->assertOk()
        ->assertJsonPath('success', true);

    $this->app['auth']->forgetGuards();

    $this->withToken($token)->getJson('/api/v1/auth/me')
        ->assertUnauthorized()
        ->assertJsonPath('success', false)
        ->assertJsonPath('error.code', 'unauthenticated');
});

test('api login with wrong credentials returns the error envelope', function () {
    User::factory()->create(['email' => 'hari@example.com', 'password' => 'password123']);

    $this->postJson('/api/v1/auth/login', [
        'email' => 'hari@example.com',
        'password' => 'wrong-password',
    ])->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonStructure(['error' => ['details' => ['email']]]);
});

test('api validation errors use the error envelope', function () {
    $this->postJson('/api/v1/auth/register', [
        'name' => '',
        'email' => 'not-an-email',
        'password' => 'short',
        'password_confirmation' => 'different',
    ])->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonPath('error.code', 'validation_failed');
});

test('unauthenticated api requests return 401 envelope', function () {
    $this->getJson('/api/v1/auth/me')
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'unauthenticated');
});
