<?php

namespace Database\Seeders;

use App\Modules\Courses\Models\CourseCategory;
use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use App\Modules\Settings\Models\Setting;
use App\Modules\Settings\Models\SettingGroup;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Database\Seeder;

/**
 * Phase 9 Courses seed: permissions, settings, admin-editable
 * category names only (NO courses are seeded as real offerings —
 * approved instructors create them). Idempotent and value-preserving
 * for settings/category edits.
 */
class CoursesSeeder extends Seeder
{
    /** slug => [group, name] — mirrored in config/askastro.php + RolePermissionSeeder matrix. */
    public const PERMISSIONS = [
        'courses.learn' => ['courses', 'Enroll in and learn from courses'],
        'courses.instructor.operate' => ['courses', 'Operate as an approved course instructor'],
        'courses.catalog.manage' => ['courses', 'Manage course categories and review courses'],
        'courses.instructors.view' => ['courses', 'View instructor applications and KYC'],
        'courses.instructors.review' => ['courses', 'Review instructor applications'],
        'courses.enrollments.view' => ['courses', 'View course enrollments'],
        'courses.refunds.manage' => ['courses', 'Issue course refunds'],
        'courses.reviews.moderate' => ['courses', 'Moderate course reviews'],
        'courses.reports.view' => ['courses', 'View course reports'],
        'courses.settings.manage' => ['courses', 'Manage course commission/refund settings'],
    ];

    /** key => [value, type, label, description] */
    public const SETTINGS = [
        'courses.enabled' => [true, 'boolean', 'Courses enabled', 'Master switch for new course enrollments.'],
        'courses.commission_percent' => [30, 'decimal', 'Global commission percent', 'Platform commission when no instructor/category override applies. Snapshotted per enrollment.'],
        'courses.refund_window_days' => [7, 'integer', 'Refund window (days)', 'Days after enrollment a student may self-refund.'],
        'courses.refund_max_progress_percent' => [20, 'integer', 'Refund max progress percent', 'Student self-refund is blocked above this progress percent.'],
        'courses.earning_settlement_days' => [7, 'integer', 'Instructor earning settlement (days)', 'Days instructor earnings stay pending before becoming withdrawable.'],
        'courses.signed_url_minutes' => [60, 'integer', 'Signed lesson file URL (minutes)', 'Expiry for signed private lesson video/PDF URLs.'],
        'courses.terms_version' => ['1.0', 'string', 'Instructor terms version', 'Recorded with each instructor terms acceptance.'],
        'courses.terms_text' => ['', 'string', 'Instructor terms text', 'Shown on the instructor application page.'],
    ];

    /** Admin-editable category names only — no courses are seeded. */
    public const CATEGORIES = [
        ['vedic-astrology-foundations', 'Vedic Astrology Foundations', 'वैदिक ज्योतिष आधार', 'वैदिक ज्योतिष आधार', 'sparkles'],
        ['kundli-chart-reading', 'Kundli & Chart Reading', 'कुण्डली पठन', 'कुंडली पठन', 'circle-dot'],
        ['panchang-muhurat', 'Panchang & Muhurat', 'पञ्चाङ्ग र मुहूर्त', 'पंचांग और मुहूर्त', 'calendar-days'],
        ['nakshatra-dasha', 'Nakshatra & Dasha', 'नक्षत्र र दशा', 'नक्षत्र और दशा', 'moon-star'],
        ['vastu-shastra', 'Vastu Shastra', 'वास्तु शास्त्र', 'वास्तु शास्त्र', 'compass'],
        ['palmistry-numerology', 'Palmistry & Numerology', 'हस्तरेखा र अङ्कशास्त्र', 'हस्तरेखा और अंकशास्त्र', 'hand'],
        ['puja-rituals', 'Puja & Rituals', 'पूजा र अनुष्ठान', 'पूजा और अनुष्ठान', 'flame'],
        ['meditation-spirituality', 'Meditation & Spirituality', 'ध्यान र आध्यात्मिकता', 'ध्यान और आध्यात्मिकता', 'flower-2'],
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
            'customer' => ['courses.learn'],
            'astrologer' => ['courses.learn'],
            'puja_provider' => ['courses.learn'],
            'shop_vendor' => ['courses.learn'],
            'instructor' => ['courses.learn', 'courses.instructor.operate'],
            'finance_manager' => ['courses.enrollments.view', 'courses.refunds.manage', 'courses.reports.view'],
            'support_agent' => ['courses.instructors.view', 'courses.enrollments.view', 'courses.reviews.moderate'],
            'content_manager' => ['courses.catalog.manage', 'courses.reviews.moderate'],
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
            ['key' => 'courses'],
            ['name' => 'Courses', 'description' => 'Courses/LMS: commission, refunds, settlement, signed URLs, instructor terms.', 'sort_order' => 150],
        );
        $sort = 0;
        foreach (self::SETTINGS as $key => [$value, $type, $label, $description]) {
            $sort += 10;
            $setting = Setting::query()->firstOrCreate(
                ['key' => $key],
                [
                    'value' => Setting::encodeValue($value), 'type' => $type, 'group' => 'courses',
                    'setting_group_id' => $group->id, 'is_public' => false, 'is_encrypted' => false,
                    'label' => $label, 'description' => $description, 'sort_order' => $sort,
                ],
            );
            $setting->fill([
                'type' => $type, 'group' => 'courses', 'setting_group_id' => $group->id,
                'label' => $label, 'description' => $description, 'sort_order' => $sort,
            ])->save();
        }

        foreach (self::CATEGORIES as $i => [$slug, $en, $ne, $hi, $icon]) {
            CourseCategory::query()->firstOrCreate(
                ['slug' => $slug],
                ['name_en' => $en, 'name_ne' => $ne, 'name_hi' => $hi, 'icon' => $icon, 'sort_order' => ($i + 1) * 10, 'is_active' => true],
            );
        }

        app(SettingsService::class)->forgetCache();
    }
}
