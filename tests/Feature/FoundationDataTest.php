<?php

use App\Models\User;
use App\Modules\Identity\Enums\AddressType;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Models\OtpChallenge;
use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\SocialAccount;
use App\Modules\Identity\Models\UserAddress;
use App\Modules\Identity\Models\UserConsent;
use App\Modules\Identity\Models\UserDevice;
use App\Modules\Identity\Models\UserProfile;
use App\Modules\Localization\Models\Translation;
use App\Modules\Notifications\Models\NotificationTemplate;
use App\Modules\Platform\Models\Country;
use App\Modules\Platform\Models\Currency;
use App\Modules\Platform\Models\FeatureFlag;
use App\Modules\Platform\Models\Locale;
use App\Modules\Settings\Models\Setting;
use App\Modules\Settings\Models\SettingGroup;
use App\Modules\Settings\Services\SettingsService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('core foundation schema exists with expected columns', function () {
    foreach ([
        'permissions', 'role_permissions', 'user_profiles', 'user_addresses',
        'countries', 'currencies', 'locales', 'user_devices', 'user_consents',
        'setting_groups', 'feature_flags', 'notification_templates',
        'otp_challenges', 'social_accounts', 'translations',
    ] as $table) {
        expect(Schema::hasTable($table))->toBeTrue("missing table {$table}");
    }

    expect(Schema::hasColumns('users', ['phone', 'phone_verified_at', 'status', 'avatar_path', 'last_login_at']))->toBeTrue()
        ->and(Schema::hasColumns('roles', ['name', 'slug', 'description', 'is_system']))->toBeTrue()
        ->and(Schema::hasColumns('settings', ['setting_group_id', 'type', 'is_public', 'is_encrypted', 'sort_order', 'label', 'description']))->toBeTrue()
        ->and(Schema::hasColumns('currencies', ['code', 'name', 'symbol', 'exponent', 'is_active', 'is_default']))->toBeTrue()
        ->and(Schema::hasColumns('otp_challenges', ['user_id', 'phone', 'purpose', 'code_hash', 'attempts', 'max_attempts', 'expires_at', 'verified_at', 'ip_address']))->toBeTrue();
});

test('user defaults to active status and phone is unique when present', function () {
    $user = User::factory()->create(['phone' => '+9779800000001']);
    User::factory()->create(['phone' => null]);
    User::factory()->create(['phone' => null]);

    expect($user->fresh()->status)->toBe(UserStatus::Active)
        ->and($user->isActive())->toBeTrue();

    expect(fn () => User::factory()->create(['phone' => '+9779800000001']))
        ->toThrow(QueryException::class);
});

test('identity relationships work through factories', function () {
    $country = Country::factory()->create(['iso2' => 'NP']);
    $user = User::factory()->create();
    $profile = UserProfile::factory()->create(['user_id' => $user->id, 'country_id' => $country->id]);
    $address = UserAddress::factory()->default()->create(['user_id' => $user->id, 'country_id' => $country->id]);
    $device = UserDevice::factory()->create(['user_id' => $user->id]);
    $consent = UserConsent::factory()->create(['user_id' => $user->id, 'consent_type' => 'terms']);
    $social = SocialAccount::factory()->create(['user_id' => $user->id, 'provider' => 'google']);

    expect($user->profile->id)->toBe($profile->id)
        ->and($profile->country->iso2)->toBe('NP')
        ->and($user->addresses)->toHaveCount(1)
        ->and($user->defaultAddress->id)->toBe($address->id)
        ->and($address->type)->toBe(AddressType::Home)
        ->and($user->devices->first()->id)->toBe($device->id)
        ->and($user->consents->first()->consent_type)->toBe('terms')
        ->and($user->socialAccounts->first()->id)->toBe($social->id)
        ->and($country->profiles)->toHaveCount(1);

    // Social tokens are encrypted at rest and hidden from serialization.
    $raw = DB::table('social_accounts')->where('id', $social->id)->value('access_token');
    expect($raw)->not->toBe($social->access_token)
        ->and($social->toArray())->not->toHaveKey('access_token');
});

test('user-owned rows cascade on user delete, country delete nulls references', function () {
    $country = Country::factory()->create();
    $user = User::factory()->create();
    UserProfile::factory()->create(['user_id' => $user->id, 'country_id' => $country->id]);
    UserAddress::factory()->create(['user_id' => $user->id]);
    UserDevice::factory()->create(['user_id' => $user->id]);
    UserConsent::factory()->create(['user_id' => $user->id]);
    SocialAccount::factory()->create(['user_id' => $user->id]);

    $country->delete();
    expect(UserProfile::first()->country_id)->toBeNull();

    $user->delete();
    expect(UserProfile::count())->toBe(0)
        ->and(UserAddress::count())->toBe(0)
        ->and(UserDevice::count())->toBe(0)
        ->and(UserConsent::count())->toBe(0)
        ->and(SocialAccount::count())->toBe(0);
});

test('otp challenge matches only a live unverified code', function () {
    $otp = OtpChallenge::factory()->create();

    expect($otp->matchesCode('123456'))->toBeTrue()
        ->and($otp->matchesCode('000000'))->toBeFalse()
        ->and(OtpChallenge::factory()->expired()->create()->matchesCode('123456'))->toBeFalse()
        ->and(OtpChallenge::factory()->verified()->create()->matchesCode('123456'))->toBeFalse()
        ->and($otp->toArray())->not->toHaveKey('code_hash');
});

test('reference data, templates, translations and setting groups relate', function () {
    $currency = Currency::factory()->create(['code' => 'NPR', 'exponent' => 2]);
    $locale = Locale::factory()->create(['code' => 'ne', 'native_name' => 'नेपाली']);
    $template = NotificationTemplate::factory()->create([
        'body' => 'Namaste {{name}}, welcome to {{app_name}}.',
        'subject' => 'Welcome {{name}}',
    ]);
    $translation = Translation::factory()->create(['locale' => 'ne', 'group' => 'app', 'key' => 'home.title']);
    $group = SettingGroup::factory()->create(['key' => 'test-group']);
    $setting = Setting::factory()->create(['setting_group_id' => $group->id, 'group' => 'test-group']);

    expect($currency->minor_unit)->toBe(2)
        ->and($locale->direction)->toBe('ltr')
        ->and($template->render(['name' => 'Sita', 'app_name' => 'ASK ASTRO']))
        ->toBe(['subject' => 'Welcome Sita', 'body' => 'Namaste Sita, welcome to ASK ASTRO.'])
        ->and($translation->value)->not->toBeEmpty()
        ->and($group->settings->first()->id)->toBe($setting->id)
        ->and($setting->settingGroup->key)->toBe('test-group');

    expect(fn () => Translation::factory()->create(['locale' => 'ne', 'group' => 'app', 'key' => 'home.title']))
        ->toThrow(QueryException::class);
    expect(fn () => NotificationTemplate::factory()->create([
        'key' => $template->key, 'locale' => $template->locale, 'channel' => $template->channel,
    ]))->toThrow(QueryException::class);
});

test('database seeder is idempotent and preserves admin edits', function () {
    $this->seed(DatabaseSeeder::class);

    $counts = fn () => [
        Role::count(), Permission::count(), DB::table('role_permissions')->count(),
        Country::count(), Currency::count(), Locale::count(),
        SettingGroup::count(), Setting::count(), FeatureFlag::count(),
        NotificationTemplate::count(),
    ];
    $before = $counts();

    // Admin edits that re-seeding must not clobber.
    app(SettingsService::class)->set('platform.name', 'ASK ASTRO Nepal');
    FeatureFlag::where('key', 'ai_astrology')->update(['is_enabled' => true]);

    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect($counts())->toBe($before)
        ->and($before)->toBe([10, 133, 389, 28, 9, 3, 25, 198, 8, 201]) // Phase 12: +1 mobile group, +7 mobile settings. Phase 11: +1 security group, +1 MFA setting. Phase 10: +18 cms/blog/marketing/support/analytics permissions, +2 groups, +19 settings, +72 templates. Phase 9: +10 courses permissions, +1 group, +8 settings (Phase 8: +12 shop permissions, +1 group, +11 settings)
        ->and(app(SettingsService::class)->get('platform.name'))->toBe('ASK ASTRO Nepal')
        ->and(FeatureFlag::where('key', 'ai_astrology')->value('is_enabled'))->toBeTruthy()
        ->and(Country::active()->first()->iso2)->toBe('NP')
        ->and(Currency::where('is_default', true)->value('code'))->toBe('NPR')
        ->and(Locale::where('is_default', true)->value('code'))->toBe('en')
        ->and(NotificationTemplate::where('key', 'otp_code')->count())->toBe(6);
});

test('legacy support role merges into support_agent without losing assignments', function () {
    $legacy = Role::factory()->create(['slug' => 'support', 'name' => 'Support']);
    $user = User::factory()->create();
    $user->roles()->attach($legacy->id, ['assigned_at' => now()->subDay()]);

    $this->seed(DatabaseSeeder::class);

    expect(Role::where('slug', 'support')->exists())->toBeFalse()
        ->and($user->fresh()->hasRole('support_agent'))->toBeTrue()
        ->and(Role::count())->toBe(10);
});

test('legacy finance role is renamed in place when finance_manager is absent', function () {
    Role::where('slug', 'finance_manager')->delete();
    $legacy = Role::factory()->create(['slug' => 'finance', 'name' => 'Finance']);
    $user = User::factory()->create();
    $user->roles()->attach($legacy->id, ['assigned_at' => now()->subDay()]);

    $this->seed(DatabaseSeeder::class);

    $renamed = Role::where('slug', 'finance_manager')->first();
    expect($renamed)->not->toBeNull()
        ->and($renamed->id)->toBe($legacy->id)
        ->and($renamed->is_system)->toBeTrue()
        ->and($user->fresh()->hasRole('finance_manager'))->toBeTrue()
        ->and(Role::where('slug', 'finance')->exists())->toBeFalse();
});

test('encrypted settings round-trip and never leak through bulk reads', function () {
    $admin = User::factory()->admin()->create();
    $service = app(SettingsService::class);

    $service->set('email.smtp_password', 's3cret-value', actor: $admin);

    expect($service->get('email.smtp_password'))->toBe('s3cret-value')
        ->and($service->isEncrypted('email.smtp_password'))->toBeTrue()
        ->and($service->all())->not->toHaveKey('email.smtp_password')
        ->and($service->publicSettings())->not->toHaveKey('email.smtp_password')
        ->and(DB::table('settings')->where('key', 'email.smtp_password')->value('value'))
        ->not->toContain('s3cret-value');

    // Even if an encrypted row is wrongly flagged public, it stays hidden.
    Setting::where('key', 'email.smtp_password')->update(['is_public' => true]);
    $service->forgetCache();
    expect($service->publicSettings())->not->toHaveKey('email.smtp_password');

    $grouped = collect($service->grouped()['email'] ?? [])->keyBy('key');
    expect($grouped['email.smtp_password']['value'])->toBeNull()
        ->and($grouped['email.smtp_password']['is_encrypted'])->toBeTrue();
    $groupedWithSecrets = collect($service->grouped(includeEncryptedValues: true)['email'])->keyBy('key');
    expect($groupedWithSecrets['email.smtp_password']['value'])->toBe('s3cret-value');

    $audit = DB::table('audit_logs')->where('action', 'settings.updated')->latest('id')->first();
    expect($audit->changes)->toContain('[redacted]')->not->toContain('s3cret-value');
});

test('public settings respect is_public and grouped retrieval is ordered', function () {
    $service = app(SettingsService::class);
    $public = $service->publicSettings();

    expect($public)->toHaveKeys(['platform.name', 'platform.default_locale', 'maintenance.enabled', 'pwa.theme_color'])
        ->and($public)->not->toHaveKeys(['commission.default_percent', 'otp.api_key', 'email.from_name'])
        ->and($public['platform.timezone'])->toBe('Asia/Kathmandu');

    $grouped = $service->grouped();
    expect(array_keys($grouped))->toContain('general', 'localization', 'email', 'otp', 'pwa', 'platform')
        ->and(collect($grouped['localization'])->pluck('key')->all())
        ->toContain('platform.default_locale', 'localization.date_format');
});

test('feature flag helper ships dark and honours rollout', function () {
    $this->seed(DatabaseSeeder::class);

    expect(feature_enabled('ai_astrology'))->toBeFalse()
        ->and(feature_enabled('does_not_exist'))->toBeFalse();

    $flag = FeatureFlag::where('key', 'ai_astrology')->first();
    $flag->update(['is_enabled' => true]);
    expect(feature_enabled('ai_astrology'))->toBeTrue();

    $user = User::factory()->create();
    $flag->update(['rollout_percentage' => 0]);
    expect(feature_enabled('ai_astrology', $user))->toBeFalse();
    $flag->update(['rollout_percentage' => 100]);
    expect(feature_enabled('ai_astrology', $user))->toBeTrue()
        ->and(feature_enabled('ai_astrology'))->toBeTrue();

    // Deterministic per user at partial rollout.
    $flag->update(['rollout_percentage' => 50]);
    expect(feature_enabled('ai_astrology', $user))->toBe(feature_enabled('ai_astrology', $user->fresh()))
        ->and(feature_enabled('ai_astrology'))->toBeFalse(); // guests excluded from partial rollout
});
