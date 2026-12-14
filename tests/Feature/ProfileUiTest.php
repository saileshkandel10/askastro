<?php

use App\Models\User;
use App\Modules\Identity\Models\UserAddress;
use App\Modules\Identity\Models\UserDevice;
use Database\Seeders\CountrySeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('customer profile, addresses and devices pages render with layout props', function () {
    $this->seed(CountrySeeder::class);
    $customer = User::factory()->withRole('customer')->create();
    $address = UserAddress::factory()->create(['user_id' => $customer->id, 'is_default' => true]);

    $this->actingAs($customer)->get('/profile')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Profile/Show')
            ->where('layout', 'customer')->where('profileBaseUrl', '/profile')
            ->has('addresses', 1)->has('consents', 5)->has('countries'));

    $this->actingAs($customer)->get('/profile/addresses')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Profile/Addresses')
            ->where('addresses.0.id', $address->id));

    $this->actingAs($customer)->get('/profile/devices')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Profile/Devices')
            ->where('layout', 'customer'));
});

test('address set-default via update and ownership protection on ui routes', function () {
    $customer = User::factory()->withRole('customer')->create();
    $other = User::factory()->withRole('customer')->create();
    $first = UserAddress::factory()->create(['user_id' => $customer->id, 'is_default' => true]);
    $second = UserAddress::factory()->create(['user_id' => $customer->id, 'is_default' => false]);
    $foreign = UserAddress::factory()->create(['user_id' => $other->id]);

    $this->actingAs($customer)->put("/profile/addresses/{$second->id}", ['is_default' => true])
        ->assertRedirect();
    expect($second->fresh()->is_default)->toBeTrue()
        ->and($first->fresh()->is_default)->toBeFalse();

    $this->actingAs($customer)->put("/profile/addresses/{$foreign->id}", ['city' => 'Hacked'])
        ->assertForbidden();
    $this->actingAs($customer)->delete("/profile/addresses/{$foreign->id}")
        ->assertForbidden();

    $this->actingAs($customer)->delete("/profile/addresses/{$second->id}")->assertRedirect();
    expect($first->fresh()->is_default)->toBeTrue(); // promoted back
});

test('profile update, avatar, password and consents via ui routes', function () {
    Storage::fake('public');
    $customer = User::factory()->withRole('customer')->create();

    $this->actingAs($customer)->put('/profile', [
        'name' => 'Updated Name', 'locale' => 'ne', 'timezone' => 'Asia/Kathmandu',
        'gender' => 'female', 'bio' => 'Namaste',
    ])->assertRedirect();
    expect($customer->fresh()->name)->toBe('Updated Name')
        ->and($customer->fresh()->profile->gender)->toBe('female');

    $this->actingAs($customer)->post('/profile/avatar', [
        'avatar' => UploadedFile::fake()->image('avatar.png', 32, 32),
    ])->assertRedirect();
    expect($customer->fresh()->avatar_path)->not->toBeNull();

    $this->actingAs($customer)->put('/profile/password', [
        'current_password' => 'wrong', 'password' => 'newpassword123',
        'password_confirmation' => 'newpassword123',
    ])->assertSessionHasErrors(['current_password']);
    $this->actingAs($customer)->put('/profile/password', [
        'current_password' => 'password', 'password' => 'newpassword123',
        'password_confirmation' => 'newpassword123',
    ])->assertRedirect();

    $this->actingAs($customer)->put('/profile/consents', [
        'consents' => ['marketing' => true, 'cookies' => false],
    ])->assertRedirect();
    expect($customer->consents()->where('consent_type', 'marketing')
        ->latest('id')->value('granted'))->toBeTrue();
});

test('device revoke ownership and logout-others password check', function () {
    $customer = User::factory()->withRole('customer')->create();
    $other = User::factory()->withRole('customer')->create();
    $mine = UserDevice::factory()->create(['user_id' => $customer->id]);
    $foreign = UserDevice::factory()->create(['user_id' => $other->id]);

    $this->actingAs($customer)->delete("/profile/devices/{$foreign->id}")->assertForbidden();
    $this->actingAs($customer)->delete("/profile/devices/{$mine->id}")->assertRedirect();
    expect($mine->fresh()->revoked_at)->not->toBeNull();

    $this->actingAs($customer)->post('/profile/devices/logout-others', ['password' => 'wrong'])
        ->assertSessionHasErrors(['password']);
    $this->actingAs($customer)->post('/profile/devices/logout-others', ['password' => 'password'])
        ->assertRedirect();
});

test('astrologer and admin profile pages use their layouts', function () {
    $astrologer = User::factory()->withRole('astrologer')->create();
    $this->actingAs($astrologer)->get('/profile')
        ->assertInertia(fn (Assert $page) => $page->where('layout', 'astrologer'));
    $this->actingAs($astrologer)->get('/profile/devices')
        ->assertInertia(fn (Assert $page) => $page->where('layout', 'astrologer'));

    $admin = User::factory()->withRole('admin')->create();
    $this->actingAs($admin)->get('/admin/profile')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Profile/Show')
            ->where('layout', 'admin')->where('profileBaseUrl', '/admin/profile')
            ->has('devices'));
    $this->actingAs($admin)->get('/admin/profile/devices')
        ->assertInertia(fn (Assert $page) => $page->component('Profile/Devices')
            ->where('layout', 'admin'));

    // Admin profile mutations work under /admin/profile.
    $this->actingAs($admin)->put('/admin/profile', ['name' => 'Admin Renamed'])
        ->assertRedirect();
    expect($admin->fresh()->name)->toBe('Admin Renamed');

    // Customers cannot reach the admin profile.
    $customer = User::factory()->withRole('customer')->create();
    $this->actingAs($customer)->get('/admin/profile')->assertForbidden();
});
