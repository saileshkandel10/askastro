<?php

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Models\UserAddress;
use App\Modules\Localization\Models\Translation;
use App\Modules\Notifications\Models\NotificationTemplate;
use App\Modules\Platform\Models\Country;
use App\Modules\Platform\Models\Currency;
use App\Modules\Platform\Models\FeatureFlag;
use App\Modules\Platform\Models\Locale;
use App\Modules\Settings\Services\SettingsService;
use Database\Seeders\CountrySeeder;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\FeatureFlagSeeder;
use Database\Seeders\LocaleSeeder;
use Database\Seeders\NotificationTemplateSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function refAdmin(string $role = 'admin'): User
{
    return User::factory()->withRole($role)->create();
}

test('countries crud with validation, referenced delete protection and audit', function () {
    $this->seed(CountrySeeder::class);
    $admin = refAdmin();

    $this->actingAs($admin)->get('/admin/countries?search=Nepal')
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Reference/Index')
            ->where('resource', 'countries')->where('rows.total', 1));
    $this->actingAs($admin)->get('/admin/countries?active=0')
        ->assertInertia(fn (Assert $page) => $page->where('rows.total', 0));

    $this->actingAs($admin)->post('/admin/countries', [
        'name' => 'Bhutan Test', 'iso2' => 'bt', 'iso3' => 'btn',
        'phone_code' => '+975', 'currency_code' => 'btn', 'sort_order' => 99, 'is_active' => true,
    ])->assertSessionHasErrors(['iso2']); // BT already seeded (case-insensitive)

    $this->actingAs($admin)->post('/admin/countries', [
        'name' => 'Testland', 'iso2' => 'tl', 'iso3' => 'tst',
        'phone_code' => '+999', 'currency_code' => 'tst', 'sort_order' => 99, 'is_active' => true,
    ])->assertRedirect('/admin/countries');
    $country = Country::where('iso2', 'TL')->firstOrFail();
    expect($country->currency_code)->toBe('TST')
        ->and(AuditLog::where('action', 'platform.country_created')->exists())->toBeTrue();

    $this->actingAs($admin)->put("/admin/countries/{$country->id}", [
        'name' => 'Testlandia', 'iso2' => 'TL', 'iso3' => 'TST',
        'phone_code' => '+999', 'currency_code' => 'TST', 'sort_order' => 98, 'is_active' => false,
    ])->assertRedirect('/admin/countries');
    expect($country->fresh()->name)->toBe('Testlandia')
        ->and(AuditLog::where('action', 'platform.country_updated')->exists())->toBeTrue();

    // Referenced by an address: delete protected.
    $owner = User::factory()->withRole('customer')->create();
    UserAddress::factory()->create(['user_id' => $owner->id, 'country_id' => $country->id]);
    $this->actingAs($admin)->delete("/admin/countries/{$country->id}")
        ->assertSessionHasErrors(['delete']);
    UserAddress::query()->delete();
    $this->actingAs($admin)->delete("/admin/countries/{$country->id}")
        ->assertRedirect('/admin/countries');
    expect(Country::find($country->id))->toBeNull()
        ->and(AuditLog::where('action', 'platform.country_deleted')->exists())->toBeTrue();
});

test('currencies crud, set-default exclusivity and default protection', function () {
    $this->seed([CurrencySeeder::class, CountrySeeder::class]);
    $admin = refAdmin();
    $npr = Currency::where('code', 'NPR')->firstOrFail();
    $usd = Currency::where('code', 'USD')->firstOrFail();
    expect($npr->is_default)->toBeTrue();

    // Default cannot be deleted, unset or deactivated directly.
    $this->actingAs($admin)->delete("/admin/currencies/{$npr->id}")
        ->assertSessionHasErrors(['delete']);
    $this->actingAs($admin)->put("/admin/currencies/{$npr->id}", [
        'code' => 'NPR', 'name' => 'Nepalese Rupee', 'symbol' => 'Rs',
        'exponent' => 2, 'is_active' => true, 'is_default' => false,
    ])->assertSessionHasErrors(['is_default']);

    // Set-default moves exclusivity and syncs the platform setting.
    $this->actingAs($admin)->post("/admin/currencies/{$usd->id}/set-default")
        ->assertRedirect();
    expect(Currency::where('is_default', true)->count())->toBe(1)
        ->and($usd->fresh()->is_default)->toBeTrue()
        ->and(app(SettingsService::class)->get('platform.default_currency'))->toBe('USD')
        ->and(AuditLog::where('action', 'platform.currency_set_default')->exists())->toBeTrue();

    // NPR is referenced by Nepal's currency_code: still protected.
    $this->actingAs($admin)->delete("/admin/currencies/{$npr->id}")
        ->assertSessionHasErrors(['delete']);

    // Create + delete an unreferenced currency.
    $this->actingAs($admin)->post('/admin/currencies', [
        'code' => 'tst', 'name' => 'Test Coin', 'symbol' => 'T',
        'exponent' => 2, 'is_active' => true, 'is_default' => false,
    ])->assertRedirect('/admin/currencies');
    $tst = Currency::where('code', 'TST')->firstOrFail();
    $this->actingAs($admin)->delete("/admin/currencies/{$tst->id}")
        ->assertRedirect('/admin/currencies');
    expect(Currency::find($tst->id))->toBeNull();

    // Creating with is_default also enforces exclusivity.
    $this->actingAs($admin)->post('/admin/currencies', [
        'code' => 'EUR', 'name' => 'Euro', 'symbol' => '€',
        'exponent' => 2, 'is_active' => true, 'is_default' => true,
    ])->assertSessionHasErrors(['code']); // EUR seeded
    $eur = Currency::where('code', 'EUR')->firstOrFail();
    $this->actingAs($admin)->put("/admin/currencies/{$eur->id}", [
        'code' => 'EUR', 'name' => 'Euro', 'symbol' => '€',
        'exponent' => 2, 'is_active' => true, 'is_default' => true,
    ])->assertRedirect('/admin/currencies');
    expect(Currency::where('is_default', true)->pluck('code')->all())->toBe(['EUR']);
});

test('locales crud, set-default exclusivity and referenced protection', function () {
    $this->seed(LocaleSeeder::class);
    $admin = refAdmin();
    $en = Locale::where('code', 'en')->firstOrFail();
    $ne = Locale::where('code', 'ne')->firstOrFail();

    $this->actingAs($admin)->get('/admin/locales')
        ->assertInertia(fn (Assert $page) => $page->where('rows.total', 3)
            ->where('defaultable', true));

    $this->actingAs($admin)->delete("/admin/locales/{$en->id}")
        ->assertSessionHasErrors(['delete']); // default

    $this->actingAs($admin)->post("/admin/locales/{$ne->id}/set-default")->assertRedirect();
    expect(Locale::where('is_default', true)->pluck('code')->all())->toBe(['ne'])
        ->and(app(SettingsService::class)->get('platform.default_locale'))->toBe('ne')
        ->and(AuditLog::where('action', 'platform.locale_set_default')->exists())->toBeTrue();

    // en is used by existing users (the admin): referenced protection.
    $this->actingAs($admin)->delete("/admin/locales/{$en->id}")
        ->assertSessionHasErrors(['delete']);

    $this->actingAs($admin)->post('/admin/locales', [
        'code' => 'fr', 'name' => 'French', 'native_name' => 'Français',
        'direction' => 'ltr', 'sort_order' => 9, 'is_active' => true, 'is_default' => false,
    ])->assertRedirect('/admin/locales');
    $fr = Locale::where('code', 'fr')->firstOrFail();
    $this->actingAs($admin)->delete("/admin/locales/{$fr->id}")->assertRedirect('/admin/locales');
    expect(Locale::find($fr->id))->toBeNull();
});

test('feature flags toggle, crud, seeded protection and audit', function () {
    $this->seed(FeatureFlagSeeder::class);
    $admin = refAdmin();
    $flag = FeatureFlag::where('key', 'otp_login')->firstOrFail();

    $this->actingAs($admin)->get('/admin/feature-flags?state=disabled')
        ->assertInertia(fn (Assert $page) => $page->component('Admin/FeatureFlags/Index')
            ->where('flags.total', 8));

    $this->actingAs($admin)->post("/admin/feature-flags/{$flag->id}/toggle")
        ->assertRedirect();
    expect($flag->fresh()->is_enabled)->toBeTrue()
        ->and(AuditLog::where('action', 'platform.feature_flag_updated')->exists())->toBeTrue();
    $this->actingAs($admin)->post("/admin/feature-flags/{$flag->id}/toggle");
    expect($flag->fresh()->is_enabled)->toBeFalse();

    // Seeded flags: key immutable, delete protected.
    $this->actingAs($admin)->put("/admin/feature-flags/{$flag->id}", [
        'key' => 'otp_v2', 'name' => 'OTP Login', 'is_enabled' => false,
    ])->assertSessionHasErrors(['key']);
    $this->actingAs($admin)->delete("/admin/feature-flags/{$flag->id}")
        ->assertSessionHasErrors(['delete']);

    // Custom flag lifecycle + rollout validation.
    $this->actingAs($admin)->post('/admin/feature-flags', [
        'key' => 'beta_search', 'name' => 'Beta Search', 'description' => 'Test',
        'is_enabled' => true, 'rollout_percentage' => 150,
    ])->assertSessionHasErrors(['rollout_percentage']);
    $this->actingAs($admin)->post('/admin/feature-flags', [
        'key' => 'beta_search', 'name' => 'Beta Search', 'description' => 'Test',
        'is_enabled' => true, 'rollout_percentage' => 25,
    ])->assertRedirect('/admin/feature-flags');
    $custom = FeatureFlag::where('key', 'beta_search')->firstOrFail();
    expect(AuditLog::where('action', 'platform.feature_flag_created')->exists())->toBeTrue();
    $this->actingAs($admin)->delete("/admin/feature-flags/{$custom->id}")
        ->assertRedirect('/admin/feature-flags');
    expect(FeatureFlag::find($custom->id))->toBeNull();
});

test('notification templates crud, preview and duplicate protection', function () {
    $this->seed(NotificationTemplateSeeder::class);
    $content = refAdmin('content_manager');
    $welcome = NotificationTemplate::where('key', 'welcome')->where('locale', 'en')
        ->where('channel', 'mail')->firstOrFail();

    $this->actingAs($content)->get('/admin/notification-templates?locale=ne&channel=mail')
        ->assertInertia(fn (Assert $page) => $page->component('Admin/NotificationTemplates/Index')
            ->where('templates.total', 5)); // + astrologer_application_approved (ne/mail)

    $this->actingAs($content)->get("/admin/notification-templates/{$welcome->id}/edit")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/NotificationTemplates/Form')
            ->where('preview.subject', 'Welcome to ASK ASTRO')
            ->where('preview.body', fn ($body) => str_contains($body, 'Sample User')));

    $this->actingAs($content)->put("/admin/notification-templates/{$welcome->id}", [
        'key' => 'welcome', 'locale' => 'en', 'channel' => 'mail',
        'subject' => 'Namaste {{name}}', 'body' => 'Welcome to {{app_name}}, {{name}}.',
        'placeholders' => ['name', 'app_name'],
    ])->assertRedirect();
    expect($welcome->fresh()->subject)->toBe('Namaste {{name}}')
        ->and(AuditLog::where('action', 'notifications.template_updated')->exists())->toBeTrue();

    // Duplicate key+locale+channel rejected.
    $this->actingAs($content)->post('/admin/notification-templates', [
        'key' => 'welcome', 'locale' => 'en', 'channel' => 'mail',
        'subject' => 'Dup', 'body' => 'Dup', 'placeholders' => [],
    ])->assertSessionHasErrors(['key']);

    $this->actingAs($content)->post('/admin/notification-templates', [
        'key' => 'booking_confirmed', 'locale' => 'en', 'channel' => 'mail',
        'subject' => 'Booked', 'body' => 'Hi {{name}}', 'placeholders' => ['name'],
    ])->assertRedirect();
    $created = NotificationTemplate::where('key', 'booking_confirmed')->firstOrFail();
    $this->actingAs($content)->delete("/admin/notification-templates/{$created->id}")
        ->assertRedirect('/admin/notification-templates');
    expect(NotificationTemplate::find($created->id))->toBeNull()
        ->and(AuditLog::where('action', 'notifications.template_deleted')->exists())->toBeTrue();
});

test('translations page lists file keys, edits and removes db overrides', function () {
    $content = refAdmin('content_manager');

    $this->actingAs($content)->get('/admin/translations?locale=en&group=app&search=nav.home')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Translations/Index')
            ->where('translations.data.0.key', 'nav.home')
            ->where('translations.data.0.source', 'file')
            ->where('translations.data.0.file_value', 'Home'));

    $this->actingAs($content)->put('/admin/translations', [
        'locale' => 'en', 'group' => 'app', 'key' => 'nav.home', 'value' => 'Homepage',
    ])->assertRedirect();
    expect(Translation::where('key', 'nav.home')->value('value'))->toBe('Homepage')
        ->and(AuditLog::where('action', 'translations.updated')->exists())->toBeTrue();

    $this->actingAs($content)->get('/admin/translations?locale=en&group=app&source=database')
        ->assertInertia(fn (Assert $page) => $page->where('translations.total', 1)
            ->where('translations.data.0.effective_value', 'Homepage'));

    $this->actingAs($content)->delete('/admin/translations', [
        'locale' => 'en', 'group' => 'app', 'key' => 'nav.home',
    ])->assertRedirect();
    expect(Translation::where('key', 'nav.home')->exists())->toBeFalse()
        ->and(AuditLog::where('action', 'translations.deleted')->exists())->toBeTrue();
});

test('audit logs index filters and detail view', function () {
    $admin = refAdmin();
    $support = refAdmin('support_agent');
    AuditLog::create(['actor_id' => $admin->id, 'action' => 'identity.user_created',
        'subject_type' => User::class, 'subject_id' => $support->id,
        'changes' => ['name' => 'X'], 'ip_address' => '127.0.0.1', 'user_agent' => 'Pest']);
    AuditLog::create(['actor_id' => $support->id, 'action' => 'settings.updated']);

    $this->actingAs($support)->get('/admin/audit-logs?action=identity.user_created')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/AuditLogs/Index')
            ->where('logs.total', 1)->where('logs.data.0.subject_type', 'User'));
    $this->actingAs($support)->get("/admin/audit-logs?actor_id={$support->id}")
        ->assertInertia(fn (Assert $page) => $page->where('logs.total', 1));
    $this->actingAs($support)->get('/admin/audit-logs?date_from=2999-01-01')
        ->assertInertia(fn (Assert $page) => $page->where('logs.total', 0));

    $log = AuditLog::where('action', 'identity.user_created')->first();
    $this->actingAs($support)->get("/admin/audit-logs/{$log->id}")
        ->assertInertia(fn (Assert $page) => $page->component('Admin/AuditLogs/Show')
            ->where('log.changes.name', 'X')->where('log.ip_address', '127.0.0.1'));
});

test('settings page grouped props and per-group save incl uploads and encrypted', function () {
    Storage::fake('public');
    $this->seed([LocaleSeeder::class, CurrencySeeder::class]);
    $admin = refAdmin();
    $finance = refAdmin('finance_manager'); // settings.view only

    $this->actingAs($finance)->get('/admin/settings')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Settings')
            ->where('canUpdate', false)->has('groupedSettings.general')
            ->has('options.locales')->has('options.currencies')->has('options.timezones'));
    $this->actingAs($finance)->post('/admin/settings', [
        'settings' => ['platform.name' => 'Hacked'],
    ])->assertForbidden();

    // Save one group (general) incl. logo upload.
    $this->actingAs($admin)->post('/admin/settings', [
        'settings' => [
            'platform.name' => 'ASK ASTRO Test',
            'general.tagline' => 'Stars, clearly',
            'general.logo' => UploadedFile::fake()->image('logo.png', 64, 64),
        ],
    ])->assertRedirect();
    $settings = app(SettingsService::class);
    expect($settings->get('platform.name'))->toBe('ASK ASTRO Test')
        ->and($settings->get('general.logo'))->not->toBe('')
        ->and(AuditLog::where('action', 'settings.updated')->exists())->toBeTrue();
    Storage::disk('public')->assertExists($settings->get('general.logo'));

    // Encrypted write-only: blank keeps, value stored encrypted + masked in props.
    $this->actingAs($admin)->post('/admin/settings', [
        'settings' => ['email.smtp_password' => 's3cret-value'],
    ])->assertRedirect();
    expect($settings->get('email.smtp_password'))->toBe('s3cret-value');
    $this->actingAs($admin)->post('/admin/settings', [
        'settings' => ['email.smtp_password' => ''],
    ])->assertRedirect();
    expect($settings->get('email.smtp_password'))->toBe('s3cret-value');
    $this->actingAs($admin)->get('/admin/settings')
        ->assertInertia(fn (Assert $page) => $page
            ->where('groupedSettings.email', fn ($items) => collect($items)
                ->firstWhere('key', 'email.smtp_password')['value'] === null));

    // Maintenance + registration toggles save through the same endpoint.
    $this->actingAs($admin)->post('/admin/settings', [
        'settings' => ['registration.enabled' => false],
    ])->assertRedirect();
    expect($settings->get('registration.enabled'))->toBeFalse();
});
