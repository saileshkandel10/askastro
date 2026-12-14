<?php

use App\Models\User;
use App\Modules\Localization\Services\TranslationService;
use App\Modules\Notifications\Notifications\WelcomeNotification;
use App\Modules\Notifications\Services\NotificationTemplateRenderer;
use Database\Seeders\NotificationTemplateSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Inertia\Testing\AssertableInertia as Assert;

test('db translations override lang files with fallback to file then key', function () {
    $translations = app(TranslationService::class);

    expect($translations->get('ne', 'app', 'nav.home'))->toBe('गृहपृष्ठ')
        ->and($translations->get('ne', 'app', 'missing.key'))->toBe('app.missing.key');

    $translations->set('ne', 'app', 'nav.home', 'मुख्य पृष्ठ');
    expect($translations->get('ne', 'app', 'nav.home'))->toBe('मुख्य पृष्ठ')
        ->and($translations->allForGroup('ne', 'app')['nav']['home'])->toBe('मुख्य पृष्ठ');

    // Shared Inertia translations pick up the DB override.
    $this->withSession(['locale' => 'ne'])->get('/')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('translations.app.nav.home', 'मुख्य पृष्ठ'));

    $translations->delete('ne', 'app', 'nav.home');
    expect($translations->get('ne', 'app', 'nav.home'))->toBe('गृहपृष्ठ');

    $this->assertDatabaseHas('audit_logs', ['action' => 'translations.updated']);
    $this->assertDatabaseHas('audit_logs', ['action' => 'translations.deleted']);
});

test('admin translation api enforces permissions and audits writes', function () {
    $contentManager = User::factory()->withRole('content_manager')->create();
    $token = $contentManager->createToken('test')->plainTextToken;

    $this->withToken($token)->putJson('/api/v1/admin/translations', [
        'locale' => 'hi', 'group' => 'app', 'key' => 'nav.home', 'value' => 'मुख्य पृष्ठ',
    ])->assertOk()->assertJsonPath('data.translation.value', 'मुख्य पृष्ठ');

    $this->withToken($token)->getJson('/api/v1/admin/translations?locale=hi&group=app')
        ->assertOk()->assertJsonPath('data.translations.0.key', 'nav.home');

    $this->withToken($token)->deleteJson('/api/v1/admin/translations', [
        'locale' => 'hi', 'group' => 'app', 'key' => 'nav.home',
    ])->assertOk();

    $customer = User::factory()->withRole('customer')->create();
    $customerToken = $customer->createToken('test')->plainTextToken;
    $this->app['auth']->forgetGuards();
    $this->withToken($customerToken)->getJson('/api/v1/admin/translations')->assertForbidden();
    $this->withToken($customerToken)->putJson('/api/v1/admin/translations', [
        'locale' => 'hi', 'group' => 'app', 'key' => 'nav.home', 'value' => 'x',
    ])->assertForbidden();
});

test('validation messages are localized in nepali and hindi', function () {
    app()->setLocale('ne');
    $validator = Validator::make(
        ['email' => 'not-an-email'],
        ['name' => 'required', 'email' => 'email', 'password' => 'min:8'],
    );
    $messages = $validator->errors()->all();
    expect(implode(' ', $messages))->toContain('आवश्यक छ')
        ->and(implode(' ', $messages))->toContain('मान्य इमेल');

    app()->setLocale('hi');
    $validator = Validator::make([], ['name' => 'required']);
    expect($validator->errors()->first('name'))->toContain('आवश्यक है');
});

test('passwords lang files have key parity across locales', function () {
    $english = array_keys(require lang_path('en/passwords.php'));
    foreach (['ne', 'hi'] as $locale) {
        expect(array_keys(require lang_path("{$locale}/passwords.php")))
            ->toEqualCanonicalizing($english);
    }
});

test('notification template renderer falls back by locale and handles missing templates', function () {
    $this->seed(NotificationTemplateSeeder::class);
    $renderer = app(NotificationTemplateRenderer::class);

    $ne = $renderer->render('welcome', 'mail', 'ne', ['name' => 'Sita', 'app_name' => 'ASK ASTRO']);
    expect($ne['subject'])->toContain('स्वागत')
        ->and($ne['body'])->toContain('Sita');

    // Unknown locale falls back to English template.
    $fallback = $renderer->render('welcome', 'mail', 'fr', ['name' => 'Sita', 'app_name' => 'ASK ASTRO']);
    expect($fallback['locale'])->toBe('en');

    expect($renderer->render('no_such_template', 'mail', 'en'))->toBeNull();
});

test('welcome notification uses the seeded template subject', function () {
    $this->seed(NotificationTemplateSeeder::class);
    Notification::fake();

    $this->postJson('/api/v1/auth/register', [
        'name' => 'Sita', 'email' => 'sita@example.com',
        'password' => 'password123', 'password_confirmation' => 'password123',
        'locale' => 'ne', 'terms' => true,
    ])->assertCreated();

    $user = User::where('email', 'sita@example.com')->firstOrFail();
    Notification::assertSentTo($user, WelcomeNotification::class,
        function ($notification) use ($user) {
            $mail = $notification->toMail($user);

            return str_contains($mail->subject, 'स्वागत')
                && $notification->via($user) === ['mail', 'database'];
        });
});
