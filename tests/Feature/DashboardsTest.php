<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to login from every dashboard', function () {
    $this->get('/dashboard')->assertRedirect('/login');
    $this->get('/astrologer/dashboard')->assertRedirect('/login');
    $this->get('/admin')->assertRedirect('/login');
});

test('customer dashboard shows the real account profile', function () {
    $customer = User::factory()->withRole('customer')->create(['locale' => 'ne']);

    $this->actingAs($customer)->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('profile.email', $customer->email)
            ->where('profile.locale', 'ne')
            ->where('roles', ['customer']));
});

test('customers see application status (not astrologer tools) and cannot access admin', function () {
    $customer = User::factory()->withRole('customer')->create();

    // Phase 2: applicants see their application status view; full
    // astrologer tools stay gated to approved astrologers.
    $this->actingAs($customer)->get('/astrologer/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Astrologer/Dashboard')
            ->where('is_approved', false));
    $this->actingAs($customer)->get('/astrologer/availability')->assertForbidden();
    $this->actingAs($customer)->get('/admin')->assertForbidden();
});

test('astrologer dashboard is gated to the astrologer role and shows real profile', function () {
    $astrologer = User::factory()->withRole('astrologer')->create();

    $this->actingAs($astrologer)->get('/astrologer/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Astrologer/Dashboard')
            ->where('profile.email', $astrologer->email)
            ->where('profile.roles', ['astrologer']));

    // An astrologer is not automatically an admin.
    $this->actingAs($astrologer)->get('/admin')->assertForbidden();
});

test('admin dashboard shows real counts, users by role and audit activity', function () {
    $admin = User::factory()->withRole('admin')->create();
    User::factory()->withRole('customer')->create();
    User::factory()->withRole('customer')->create();
    User::factory()->withRole('astrologer')->create();

    $this->actingAs($admin)->get('/admin')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Dashboard')
            ->where('stats.total_users', 4)
            ->where('stats.total_roles', 10)
            ->where('stats.total_settings', fn ($count) => $count > 0)
            ->has('usersByRole', 10)
            ->has('recentAudit'));
});

test('super_admin can access the admin dashboard', function () {
    $superAdmin = User::factory()->withRole('super_admin')->create();

    $this->actingAs($superAdmin)->get('/admin')->assertOk();
});

test('admin global search finds real users and settings', function () {
    $admin = User::factory()->withRole('admin')->create();
    $target = User::factory()->withRole('customer')->create([
        'name' => 'Searchable Person',
        'email' => 'searchable@example.com',
    ]);

    $this->actingAs($admin)->get('/admin?q=searchable@example.com')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('search.query', 'searchable@example.com')
            ->where('search.results.users.0.id', $target->id)
            ->where('search.results.users.0.roles', ['customer']));

    $this->actingAs($admin)->get('/admin?q=platform.name')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('search.results.settings.0.key', 'platform.name'));
});
