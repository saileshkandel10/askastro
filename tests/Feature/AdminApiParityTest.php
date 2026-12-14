<?php

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Models\Permission;
use App\Modules\Notifications\Models\NotificationTemplate;
use App\Modules\Platform\Models\Country;
use App\Modules\Platform\Models\Currency;
use App\Modules\Platform\Models\Locale;
use App\Modules\Settings\Services\SettingsService;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\LocaleSeeder;

/*
 * Stage 4 API parity: permissions, countries, currencies, locales and
 * notification templates under /api/v1/admin — same envelope, permission
 * middleware, shared definitions/requests and audited service as the web
 * panel. Each resource: forbidden for actors without the permission,
 * happy-path CRUD for permitted actors, audit entries asserted.
 */

function parityApiAs($test, User $user)
{
    // Sanctum guard caches the resolved user between calls in one test.
    auth()->forgetGuards();

    return $test->withToken($user->createToken('test')->plainTextToken);
}

test('api admin permissions index and metadata update with matrix enforcement', function () {
    $customer = User::factory()->withRole('customer')->create();
    $admin = User::factory()->withRole('admin')->create(); // view, not update
    $super = User::factory()->withRole('super_admin')->create();
    $permission = Permission::where('slug', 'users.view')->firstOrFail();

    parityApiAs($this, $customer)->getJson('/api/v1/admin/permissions')->assertForbidden();
    parityApiAs($this, $customer)->putJson("/api/v1/admin/permissions/{$permission->id}", [
        'name' => 'Hacked', 'group' => 'users',
    ])->assertForbidden();

    parityApiAs($this, $admin)->getJson('/api/v1/admin/permissions?search=users.view')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.permissions.0.slug', 'users.view')
        ->assertJsonStructure(['data' => ['permissions', 'pagination']]);

    // Admin lacks permissions.update in the seeded matrix.
    parityApiAs($this, $admin)->putJson("/api/v1/admin/permissions/{$permission->id}", [
        'name' => 'Hacked', 'group' => 'users',
    ])->assertForbidden();

    parityApiAs($this, $super)->putJson("/api/v1/admin/permissions/{$permission->id}", [
        'name' => 'View platform users', 'group' => 'users',
        'description' => 'Can browse the user list', 'slug' => 'users.browse',
    ])->assertOk()
        ->assertJsonPath('data.permission.name', 'View platform users')
        ->assertJsonPath('data.permission.slug', 'users.view'); // slug immutable

    expect(AuditLog::where('action', 'identity.permission_updated')
        ->where('subject_id', $permission->id)->exists())->toBeTrue();
});

test('api admin countries crud with normalization, validation and audit', function () {
    $customer = User::factory()->withRole('customer')->create();
    $content = User::factory()->withRole('content_manager')->create(); // no countries.*
    $admin = User::factory()->withRole('admin')->create();

    parityApiAs($this, $customer)->getJson('/api/v1/admin/countries')->assertForbidden();
    parityApiAs($this, $content)->getJson('/api/v1/admin/countries')->assertForbidden();
    parityApiAs($this, $content)->postJson('/api/v1/admin/countries', [
        'name' => 'Nepal', 'iso2' => 'NP', 'iso3' => 'NPL',
        'phone_code' => '+977', 'currency_code' => 'NPR',
    ])->assertForbidden();

    $created = parityApiAs($this, $admin)->postJson('/api/v1/admin/countries', [
        'name' => 'Nepal', 'iso2' => 'np', 'iso3' => 'npl',
        'phone_code' => '+977', 'currency_code' => 'npr',
        'sort_order' => 1, 'is_active' => true,
    ])->assertCreated()
        ->assertJsonPath('data.country.iso2', 'NP') // codes upper-cased
        ->assertJsonPath('data.country.currency_code', 'NPR');
    $id = $created->json('data.country.id');
    expect(AuditLog::where('action', 'platform.country_created')->where('subject_id', $id)->exists())->toBeTrue();

    // Duplicate ISO code rejected (case-insensitive via normalization).
    parityApiAs($this, $admin)->postJson('/api/v1/admin/countries', [
        'name' => 'Nepal Again', 'iso2' => 'np', 'iso3' => 'NPX',
        'phone_code' => '+977', 'currency_code' => 'NPR',
    ])->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed');

    parityApiAs($this, $admin)->getJson('/api/v1/admin/countries?search=nep')
        ->assertOk()->assertJsonPath('data.pagination.total', 1);
    parityApiAs($this, $admin)->getJson("/api/v1/admin/countries/{$id}")
        ->assertOk()->assertJsonPath('data.country.name', 'Nepal');
    parityApiAs($this, $admin)->getJson('/api/v1/admin/countries/999999')
        ->assertNotFound()->assertJsonPath('error.code', 'not_found');

    parityApiAs($this, $admin)->putJson("/api/v1/admin/countries/{$id}", [
        'name' => 'Nepal (updated)', 'iso2' => 'NP', 'iso3' => 'NPL',
        'phone_code' => '+977', 'currency_code' => 'NPR', 'is_active' => true,
    ])->assertOk()->assertJsonPath('data.country.name', 'Nepal (updated)');

    parityApiAs($this, $admin)->deleteJson("/api/v1/admin/countries/{$id}")
        ->assertOk()->assertJsonPath('success', true);
    expect(Country::find($id))->toBeNull()
        ->and(AuditLog::where('action', 'platform.country_deleted')->exists())->toBeTrue();
});

test('api admin currencies crud and transactional set-default syncs settings', function () {
    $this->seed(CurrencySeeder::class);
    $customer = User::factory()->withRole('customer')->create();
    $admin = User::factory()->withRole('admin')->create();
    $npr = Currency::where('code', 'NPR')->firstOrFail();
    expect($npr->is_default)->toBeTrue();

    parityApiAs($this, $customer)->getJson('/api/v1/admin/currencies')->assertForbidden();
    parityApiAs($this, $customer)->postJson("/api/v1/admin/currencies/{$npr->id}/set-default")
        ->assertForbidden();

    $created = parityApiAs($this, $admin)->postJson('/api/v1/admin/currencies', [
        'code' => 'nzd', 'name' => 'New Zealand Dollar', 'symbol' => 'NZ$',
        'exponent' => 2, 'is_active' => true,
    ])->assertCreated()->assertJsonPath('data.currency.code', 'NZD');
    $nzdId = $created->json('data.currency.id');

    parityApiAs($this, $admin)->getJson('/api/v1/admin/currencies?search=NZD')
        ->assertOk()->assertJsonPath('data.currencies.0.code', 'NZD');

    parityApiAs($this, $admin)->postJson("/api/v1/admin/currencies/{$nzdId}/set-default")
        ->assertOk()->assertJsonPath('data.currency.is_default', true);
    expect(Currency::where('is_default', true)->count())->toBe(1)
        ->and($npr->fresh()->is_default)->toBeFalse()
        ->and(app(SettingsService::class)->get('platform.default_currency'))->toBe('NZD')
        ->and(AuditLog::where('action', 'platform.currency_set_default')->exists())->toBeTrue();

    // Default currency cannot be deleted or unset via update.
    parityApiAs($this, $admin)->deleteJson("/api/v1/admin/currencies/{$nzdId}")->assertUnprocessable();
    parityApiAs($this, $admin)->putJson("/api/v1/admin/currencies/{$nzdId}", [
        'code' => 'NZD', 'name' => 'New Zealand Dollar', 'symbol' => 'NZ$',
        'exponent' => 2, 'is_active' => true, 'is_default' => false,
    ])->assertUnprocessable();

    // Restore NPR as default, then NZD is deletable.
    parityApiAs($this, $admin)->postJson("/api/v1/admin/currencies/{$npr->id}/set-default")->assertOk();
    parityApiAs($this, $admin)->deleteJson("/api/v1/admin/currencies/{$nzdId}")->assertOk();
    expect(Currency::find($nzdId))->toBeNull();
});

test('api admin locales crud, content manager view-only, set-default syncs settings', function () {
    $this->seed(LocaleSeeder::class);
    $customer = User::factory()->withRole('customer')->create();
    $content = User::factory()->withRole('content_manager')->create(); // locales.view only
    $admin = User::factory()->withRole('admin')->create();
    $en = Locale::where('code', 'en')->firstOrFail();

    parityApiAs($this, $customer)->getJson('/api/v1/admin/locales')->assertForbidden();
    parityApiAs($this, $content)->getJson('/api/v1/admin/locales')
        ->assertOk()->assertJsonPath('success', true);
    parityApiAs($this, $content)->postJson('/api/v1/admin/locales', [
        'code' => 'fr', 'name' => 'French', 'native_name' => 'Français', 'direction' => 'ltr',
    ])->assertForbidden();

    $created = parityApiAs($this, $admin)->postJson('/api/v1/admin/locales', [
        'code' => 'fr', 'name' => 'French', 'native_name' => 'Français',
        'direction' => 'ltr', 'sort_order' => 9, 'is_active' => true,
    ])->assertCreated()->assertJsonPath('data.locale.code', 'fr');
    $frId = $created->json('data.locale.id');
    expect(AuditLog::where('action', 'platform.locale_created')->where('subject_id', $frId)->exists())->toBeTrue();

    parityApiAs($this, $admin)->putJson("/api/v1/admin/locales/{$frId}", [
        'code' => 'fr', 'name' => 'French (updated)', 'native_name' => 'Français',
        'direction' => 'ltr', 'is_active' => true,
    ])->assertOk()->assertJsonPath('data.locale.name', 'French (updated)');

    parityApiAs($this, $admin)->postJson("/api/v1/admin/locales/{$frId}/set-default")
        ->assertOk()->assertJsonPath('data.locale.is_default', true);
    expect(Locale::where('is_default', true)->count())->toBe(1);

    // Default locale delete-protected; restore en (syncs platform setting).
    parityApiAs($this, $admin)->deleteJson("/api/v1/admin/locales/{$frId}")->assertUnprocessable();
    parityApiAs($this, $admin)->postJson("/api/v1/admin/locales/{$en->id}/set-default")->assertOk();
    expect(app(SettingsService::class)->get('platform.default_locale'))->toBe('en')
        ->and(AuditLog::where('action', 'platform.locale_set_default')->exists())->toBeTrue();

    parityApiAs($this, $admin)->deleteJson("/api/v1/admin/locales/{$frId}")->assertOk();
    expect(Locale::find($frId))->toBeNull();
});

test('api admin notification templates crud with duplicate protection and audit', function () {
    $customer = User::factory()->withRole('customer')->create();
    $content = User::factory()->withRole('content_manager')->create(); // full template CRUD
    $support = User::factory()->withRole('support_agent')->create(); // no template permissions

    parityApiAs($this, $customer)->getJson('/api/v1/admin/notification-templates')->assertForbidden();
    parityApiAs($this, $support)->getJson('/api/v1/admin/notification-templates')->assertForbidden();

    $created = parityApiAs($this, $content)->postJson('/api/v1/admin/notification-templates', [
        'key' => 'stage4_probe', 'locale' => 'en', 'channel' => 'mail',
        'subject' => 'Hello {{name}}', 'body' => 'Namaste {{name}} from {{app_name}}',
        'placeholders' => ['name', 'app_name', 'name'],
    ])->assertCreated()
        ->assertJsonPath('data.notification_template.key', 'stage4_probe')
        ->assertJsonPath('data.notification_template.placeholders', ['name', 'app_name']);
    $id = $created->json('data.notification_template.id');
    expect(AuditLog::where('action', 'notifications.template_created')->where('subject_id', $id)->exists())->toBeTrue();

    // Duplicate key+locale+channel rejected with a validation error.
    parityApiAs($this, $content)->postJson('/api/v1/admin/notification-templates', [
        'key' => 'stage4_probe', 'locale' => 'en', 'channel' => 'mail', 'body' => 'Again',
    ])->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed');

    parityApiAs($this, $content)->getJson('/api/v1/admin/notification-templates?search=stage4&locale=en&channel=mail')
        ->assertOk()->assertJsonPath('data.pagination.total', 1);
    parityApiAs($this, $content)->getJson("/api/v1/admin/notification-templates/{$id}")
        ->assertOk()->assertJsonPath('data.notification_template.subject', 'Hello {{name}}');

    parityApiAs($this, $content)->putJson("/api/v1/admin/notification-templates/{$id}", [
        'key' => 'stage4_probe', 'locale' => 'en', 'channel' => 'mail',
        'subject' => 'Updated {{name}}', 'body' => 'Updated body {{name}}',
        'placeholders' => ['name'],
    ])->assertOk()->assertJsonPath('data.notification_template.subject', 'Updated {{name}}');

    parityApiAs($this, $support)->deleteJson("/api/v1/admin/notification-templates/{$id}")
        ->assertForbidden();
    parityApiAs($this, $content)->deleteJson("/api/v1/admin/notification-templates/{$id}")
        ->assertOk()->assertJsonPath('success', true);
    expect(NotificationTemplate::find($id))->toBeNull()
        ->and(AuditLog::where('action', 'notifications.template_deleted')->exists())->toBeTrue();
});
