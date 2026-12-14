<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guest can switch language and it persists in the session', function () {
    $this->post('/locale', ['locale' => 'ne'])
        ->assertRedirect()
        ->assertSessionHas('locale', 'ne');

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->where('locale', 'ne')
            ->where('translations.app.nav.home', 'गृहपृष्ठ'));
});

test('authenticated user locale is saved to their profile', function () {
    $user = User::factory()->withRole('customer')->create(['locale' => 'en']);

    $this->actingAs($user)
        ->post('/locale', ['locale' => 'hi'])
        ->assertRedirect();

    expect($user->fresh()->locale)->toBe('hi');

    $this->actingAs($user->fresh())
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->where('locale', 'hi')
            ->where('translations.app.nav.dashboard', 'डैशबोर्ड'));
});

test('unsupported locale is rejected', function () {
    $this->post('/locale', ['locale' => 'fr'])
        ->assertSessionHasErrors('locale');
});

test('all three locales have the same app and auth translation keys', function () {
    $flatten = function (array $array, string $prefix = '') use (&$flatten): array {
        $keys = [];
        foreach ($array as $key => $value) {
            $full = $prefix === '' ? $key : "{$prefix}.{$key}";
            $keys = is_array($value)
                ? array_merge($keys, $flatten($value, $full))
                : [...$keys, $full];
        }

        return $keys;
    };

    foreach (['app', 'auth'] as $file) {
        $english = $flatten(require lang_path("en/{$file}.php"));

        foreach (['ne', 'hi'] as $locale) {
            $translated = $flatten(require lang_path("{$locale}/{$file}.php"));
            expect($translated)->toEqualCanonicalizing($english);
        }
    }
});
