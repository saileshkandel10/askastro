<?php

namespace Database\Seeders;

use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use App\Modules\Settings\Models\Setting;
use App\Modules\Settings\Models\SettingGroup;
use App\Modules\Settings\Services\SettingsService;
use App\Modules\Shop\Models\ShopCategory;
use App\Modules\Shop\Models\ShopProvince;
use Illuminate\Database\Seeder;

/**
 * Phase 8 AstroShop seed: permissions, settings, admin-editable
 * category names only (NO products are seeded as real offerings —
 * approved vendors create them) and Nepal province reference data.
 * Idempotent and value-preserving for settings/category edits.
 */
class ShopSeeder extends Seeder
{
    /** slug => [group, name] — mirrored in config/askastro.php + RolePermissionSeeder matrix. */
    public const PERMISSIONS = [
        'shop.buy' => ['shop', 'Buy from AstroShop'],
        'shop.vendor.operate' => ['shop', 'Operate as an approved AstroShop vendor'],
        'shop.catalog.manage' => ['shop', 'Manage AstroShop categories and moderate products'],
        'shop.vendors.view' => ['shop', 'View AstroShop vendor applications and KYC'],
        'shop.vendors.review' => ['shop', 'Review AstroShop vendor applications'],
        'shop.orders.view' => ['shop', 'View AstroShop orders'],
        'shop.orders.manage' => ['shop', 'Manage AstroShop orders and fulfillment'],
        'shop.refunds.manage' => ['shop', 'Issue AstroShop refunds'],
        'shop.returns.manage' => ['shop', 'Review AstroShop returns'],
        'shop.coupons.manage' => ['shop', 'Manage AstroShop coupons'],
        'shop.reports.view' => ['shop', 'View AstroShop reports'],
        'shop.settings.manage' => ['shop', 'Manage AstroShop commission/shipping/COD settings'],
    ];

    /** key => [value, type, label, description] */
    public const SETTINGS = [
        'shop.enabled' => [true, 'boolean', 'AstroShop enabled', 'Master switch for new AstroShop orders.'],
        'shop.cod_enabled' => [true, 'boolean', 'Cash on delivery enabled', 'Allow COD checkout in AstroShop.'],
        'shop.commission_percent' => [10, 'decimal', 'Global commission percent', 'Platform commission when no vendor/category override applies. Snapshotted per order line.'],
        'shop.shipping_flat_paisa' => [15000, 'integer', 'Flat shipping (paisa)', 'Default delivery charge when no zone rate matches.'],
        'shop.shipping_free_above_paisa' => [0, 'integer', 'Free shipping above (paisa)', 'After-discount subtotal at/above which shipping is free. 0 disables.'],
        'shop.shipping_zone_rates' => [[], 'json', 'Shipping zone rates', 'JSON map of province slug to paisa, e.g. {"bagmati":10000,"karnali":35000}.'],
        'shop.reservation_minutes' => [60, 'integer', 'Payment reservation (minutes)', 'How long stock is reserved for an unpaid gateway order.'],
        'shop.return_window_days' => [7, 'integer', 'Return window (days)', 'Days after delivery a customer may request a return.'],
        'shop.earning_settlement_days' => [7, 'integer', 'Vendor earning settlement (days)', 'Days vendor earnings stay pending before becoming withdrawable.'],
        'shop.terms_version' => ['1.0', 'string', 'Vendor terms version', 'Recorded with each vendor terms acceptance.'],
        'shop.terms_text' => ['', 'string', 'Vendor terms text', 'Shown on the vendor application page.'],
    ];

    /** Admin-editable category names only — no products are seeded. */
    public const CATEGORIES = [
        ['rudraksha', 'Rudraksha', 'रुद्राक्ष', 'रुद्राक्ष', 'circle-dot'],
        ['gemstones', 'Gemstones', 'रत्नहरू', 'रत्न', 'gem'],
        ['yantras', 'Yantras', 'यन्त्रहरू', 'यंत्र', 'shapes'],
        ['puja-materials', 'Puja Materials', 'पूजा सामग्री', 'पूजा सामग्री', 'flame'],
        ['books', 'Books', 'पुस्तकहरू', 'पुस्तकें', 'book-open'],
        ['accessories', 'Accessories', 'सहायक सामग्री', 'सहायक सामग्री', 'sparkles'],
        ['gifts', 'Gifts', 'उपहारहरू', 'उपहार', 'gift'],
        ['idols', 'Idols & Statues', 'मूर्तिहरू', 'मूर्तियाँ', 'landmark'],
    ];

    /** Nepal's seven provinces — reference data for delivery addresses/shipping zones. */
    public const PROVINCES = [
        ['koshi', 'Koshi', 'कोशी', 'कोशी'],
        ['madhesh', 'Madhesh', 'मधेश', 'मधेश'],
        ['bagmati', 'Bagmati', 'बागमती', 'बागमती'],
        ['gandaki', 'Gandaki', 'गण्डकी', 'गंडकी'],
        ['lumbini', 'Lumbini', 'लुम्बिनी', 'लुम्बिनी'],
        ['karnali', 'Karnali', 'कर्णाली', 'कर्णाली'],
        ['sudurpashchim', 'Sudurpashchim', 'सुदूरपश्चिम', 'सुदूरपश्चिम'],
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
            'customer' => ['shop.buy'],
            'astrologer' => ['shop.buy'],
            'puja_provider' => ['shop.buy'],
            'shop_vendor' => ['shop.buy', 'shop.vendor.operate'],
            'instructor' => ['shop.buy'],
            'finance_manager' => ['shop.orders.view', 'shop.refunds.manage', 'shop.reports.view'],
            'support_agent' => ['shop.orders.view', 'shop.vendors.view', 'shop.returns.manage'],
            'content_manager' => ['shop.catalog.manage', 'shop.coupons.manage'],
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

        $group = SettingGroup::query()->updateOrCreate(
            ['key' => 'shop'],
            ['name' => 'AstroShop', 'description' => 'AstroShop commerce: commission, shipping, COD, reservations, returns, vendor terms.', 'sort_order' => 140],
        );
        $sort = 0;
        foreach (self::SETTINGS as $key => [$value, $type, $label, $description]) {
            $sort += 10;
            $setting = Setting::query()->firstOrCreate(
                ['key' => $key],
                [
                    'value' => Setting::encodeValue($value), 'type' => $type, 'group' => 'shop',
                    'setting_group_id' => $group->id, 'is_public' => false, 'is_encrypted' => false,
                    'label' => $label, 'description' => $description, 'sort_order' => $sort,
                ],
            );
            $setting->fill([
                'type' => $type, 'group' => 'shop', 'setting_group_id' => $group->id,
                'label' => $label, 'description' => $description, 'sort_order' => $sort,
            ])->save();
        }

        foreach (self::CATEGORIES as $i => [$slug, $en, $ne, $hi, $icon]) {
            ShopCategory::query()->firstOrCreate(
                ['slug' => $slug],
                ['name_en' => $en, 'name_ne' => $ne, 'name_hi' => $hi, 'icon' => $icon, 'sort_order' => ($i + 1) * 10, 'is_active' => true],
            );
        }

        foreach (self::PROVINCES as $i => [$slug, $en, $ne, $hi]) {
            ShopProvince::query()->firstOrCreate(
                ['slug' => $slug],
                ['name_en' => $en, 'name_ne' => $ne, 'name_hi' => $hi, 'sort_order' => ($i + 1) * 10, 'is_active' => true],
            );
        }

        app(SettingsService::class)->forgetCache();
    }
}
