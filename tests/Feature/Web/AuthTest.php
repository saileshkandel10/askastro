<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('home page renders the Inertia home component with translations', function () {
    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->where('locale', 'en')
            ->has('translations.app.home.hero_title')
            ->where('auth.user', null));
});

test('guests are redirected from the dashboard to login', function () {
    $this->get('/dashboard')->assertRedirect('/login');
});

test('a visitor can register, gets the customer role and lands on the dashboard', function () {
    $response = $this->post('/register', [
        'name' => 'Sita Sharma',
        'email' => 'sita@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'locale' => 'ne',
        'terms' => true,
    ]);

    $response->assertRedirect('/dashboard');
    $this->assertAuthenticated();

    $user = User::where('email', 'sita@example.com')->firstOrFail();
    expect($user->hasRole('customer'))->toBeTrue()
        ->and($user->locale)->toBe('ne');

    $this->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('roles', ['customer']));
});

test('a registered user can log in and log out via the web', function () {
    $user = User::factory()->withRole('customer')->create([
        'email' => 'ram@example.com',
        'password' => 'password123',
    ]);

    $this->post('/login', [
        'email' => 'ram@example.com',
        'password' => 'password123',
    ])->assertRedirect('/dashboard');

    $this->assertAuthenticatedAs($user);

    $this->post('/logout')->assertRedirect('/');
    $this->assertGuest();
});

test('web login rejects wrong credentials', function () {
    User::factory()->create(['email' => 'ram@example.com', 'password' => 'password123']);

    $this->post('/login', [
        'email' => 'ram@example.com',
        'password' => 'wrong-password',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
});
