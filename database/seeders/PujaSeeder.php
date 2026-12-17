<?php

namespace Database\Seeders;

use App\Modules\Finance\Models\LedgerAccount;
use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use App\Modules\Puja\Models\PujaCategory;
use App\Modules\Settings\Models\Setting;
use App\Modules\Settings\Models\SettingGroup;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Database\Seeder;

/**
 * Phase 7 e-Puja seed: permissions, settings, clearly admin-editable
 * ritual category names only (NO services/packages are seeded as real
 * offerings — admins create them), and the provider-receivable ledger
 * account used by post-capture refund clawback. Idempotent and
 * value-preserving for settings and category edits.
 */
class PujaSeeder extends Seeder
{
    /** slug => [group, name] — mirrored in config/askastro.php + RolePermissionSeeder matrix. */
    public const PERMISSIONS = [
        'puja.book' => ['puja', 'Book e-Puja services'],
        'puja.provider.operate' => ['puja', 'Operate as an approved puja provider'],
        'puja.catalog.manage' => ['puja', 'Manage e-Puja catalog'],
        'puja.providers.view' => ['puja', 'View puja provider applications and KYC'],
        'puja.providers.review' => ['puja', 'Review puja provider applications'],
        'puja.bookings.view' => ['puja', 'View e-Puja bookings'],
        'puja.bookings.manage' => ['puja', 'Assign and manage e-Puja bookings'],
        'puja.refunds.manage' => ['puja', 'Issue e-Puja refunds'],
        'puja.disputes.resolve' => ['puja', 'Resolve e-Puja disputes'],
        'puja.reports.view' => ['puja', 'View e-Puja reports'],
    ];

    /** key => [value, type, label, description] */
    public const SETTINGS = [
        'puja.enabled' => [true, 'boolean', 'e-Puja enabled', 'Master switch for new e-Puja bookings.'],
        'puja.auto_assign' => [false, 'boolean', 'Auto-assign providers', 'On payment, assign the first eligible approved provider automatically.'],
        'puja.booking_lead_hours' => [12, 'integer', 'Booking lead time (hours)', 'Minimum hours between booking and service start.'],
        'puja.max_advance_days' => [90, 'integer', 'Max advance booking (days)', 'How far ahead a puja can be booked.'],
        'puja.cancel_full_refund_hours' => [72, 'integer', 'Full-refund cancellation window (hours)', 'Cancel at least this many hours before start for a 100% refund.'],
        'puja.cancel_partial_refund_hours' => [24, 'integer', 'Partial-refund cancellation window (hours)', 'Cancel at least this many hours before start for the partial refund below.'],
        'puja.cancel_partial_refund_percent' => [50, 'integer', 'Partial refund percent', 'Refund percent inside the partial window; later cancellations refund 0%.'],
        'puja.dispute_window_hours' => [72, 'integer', 'Dispute / auto-confirm window (hours)', 'After completion the customer may dispute; afterwards the hold auto-captures.'],
        'puja.terms_version' => ['1.0', 'string', 'Provider terms version', 'Recorded with each provider terms acceptance.'],
        'puja.terms_text' => ['', 'string', 'Provider terms text', 'Shown on the provider application page.'],
    ];

    /** Admin-editable category names only — no priced services are seeded. */
    public const CATEGORIES = [
        ['home-puja', 'Home Puja', 'गृह पूजा', 'गृह पूजा', 'flame'],
        ['prosperity', 'Prosperity & Business', 'समृद्धि र व्यवसाय', 'समृद्धि और व्यवसाय', 'coins'],
        ['health-peace', 'Health & Peace', 'स्वास्थ्य र शान्ति', 'स्वास्थ्य और शांति', 'heart'],
        ['life-events', 'Life Events', 'जीवनका अवसरहरू', 'जीवन के अवसर', 'sparkles'],
        ['ancestors', 'Ancestors & Remembrance', 'पितृ र स्मरण', 'पितृ और स्मरण', 'moon-star'],
        ['festivals', 'Festivals & Special Days', 'चाडपर्व र विशेष दिन', 'त्योहार और विशेष दिन', 'sun'],
    ];

    public function run(): void
    {
        $permissions = [];
        foreach (self::PERMISSIONS as $slug => [$group, $name]) {
            $permissions[$slug] = Permission::query()->updateOrCreate(
                ['slug' => $slug], ['name' => $name, 'group' => $group],
            );
        }

        $grants = [
            'customer' => ['puja.book'],
            'astrologer' => ['puja.book'],
            'puja_provider' => ['puja.book', 'puja.provider.operate'],
            'shop_vendor' => ['puja.book'],
            'instructor' => ['puja.book'],
            'finance_manager' => ['puja.bookings.view', 'puja.refunds.manage', 'puja.reports.view'],
            'support_agent' => ['puja.bookings.view', 'puja.providers.view', 'puja.disputes.resolve'],
            'content_manager' => ['puja.catalog.manage'],
            'admin' => array_keys(self::PERMISSIONS),
            'super_admin' => array_keys(self::PERMISSIONS),
        ];
        foreach ($grants as $roleSlug => $slugs) {
            $role = Role::query()->where('slug', $roleSlug)->first();
            if ($role) {
                $role->permissions()->syncWithoutDetaching(
                    collect($slugs)->map(fn (string $s) => $permissions[$s]->id)->all()
                );
            }
        }

        LedgerAccount::query()->updateOrCreate(
            ['code' => '1300'],
            ['name' => 'Provider receivable (refund clawback)', 'type' => 'asset', 'currency' => 'NPR', 'normal_balance' => 'debit', 'is_system' => true, 'is_active' => true],
        );

        $group = SettingGroup::query()->updateOrCreate(
            ['key' => 'puja'],
            ['name' => 'e-Puja', 'description' => 'e-Puja marketplace: booking windows, cancellation tiers, dispute window, provider terms.', 'sort_order' => 130],
        );
        $sort = 0;
        foreach (self::SETTINGS as $key => [$value, $type, $label, $description]) {
            $sort += 10;
            $setting = Setting::query()->firstOrCreate(
                ['key' => $key],
                [
                    'value' => Setting::encodeValue($value), 'type' => $type, 'group' => 'puja',
                    'setting_group_id' => $group->id, 'is_public' => false, 'is_encrypted' => false,
                    'label' => $label, 'description' => $description, 'sort_order' => $sort,
                ],
            );
            $setting->fill([
                'type' => $type, 'group' => 'puja', 'setting_group_id' => $group->id,
                'label' => $label, 'description' => $description, 'sort_order' => $sort,
            ])->save();
        }

        foreach (self::CATEGORIES as $i => [$slug, $en, $ne, $hi, $icon]) {
            PujaCategory::query()->firstOrCreate(
                ['slug' => $slug],
                ['name_en' => $en, 'name_ne' => $ne, 'name_hi' => $hi, 'icon' => $icon, 'sort_order' => ($i + 1) * 10, 'is_active' => true],
            );
        }

        app(SettingsService::class)->forgetCache();
    }
}
