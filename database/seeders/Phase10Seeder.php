<?php
namespace Database\Seeders;

use App\Modules\Cms\Models\BlogCategory;
use App\Modules\Cms\Models\CmsPage;
use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use App\Modules\Marketing\Models\MembershipPlan;
use App\Modules\Notifications\Models\NotificationTemplate;
use App\Modules\Settings\Models\Setting;
use App\Modules\Settings\Models\SettingGroup;
use App\Modules\Settings\Services\SettingsService;
use App\Modules\Support\Models\SupportCategory;
use Illuminate\Database\Seeder;

/**
 * Phase 10 seed: permissions, settings, CMS system pages (policy pages
 * are honest DRAFTS marked needs_legal_review — not final legal advice),
 * blog/support category names, membership plans (admin-editable prices),
 * notification templates. No blog posts, banners or coupons are seeded.
 * Idempotent; admin edits are preserved (firstOrCreate).
 */
class Phase10Seeder extends Seeder
{
    public const PERMISSIONS = [
        'cms.pages.view' => ['cms', 'View CMS pages'],
        'cms.pages.update' => ['cms', 'Create and edit CMS pages (draft)'],
        'cms.publish' => ['cms', 'Publish CMS pages'],
        'blog.view' => ['blog', 'View blog posts in admin'],
        'blog.create' => ['blog', 'Create blog drafts'],
        'blog.update' => ['blog', 'Edit blog posts and submit for review'],
        'blog.publish' => ['blog', 'Approve, publish and schedule blog posts'],
        'blog.categories.manage' => ['blog', 'Manage blog categories'],
        'marketing.banners.manage' => ['marketing', 'Manage homepage banners and sections'],
        'marketing.coupons.manage' => ['marketing', 'Manage coupons and campaigns'],
        'marketing.referrals.view' => ['marketing', 'View referral reports'],
        'marketing.referrals.manage' => ['marketing', 'Approve or void referrals'],
        'marketing.memberships.manage' => ['marketing', 'Manage membership plans and members'],
        'support.tickets.view' => ['support', 'View support tickets'],
        'support.tickets.manage' => ['support', 'Reply, assign and resolve support tickets'],
        'support.categories.manage' => ['support', 'Manage support categories'],
        'analytics.view' => ['analytics', 'View admin analytics'],
        'notifications.deliveries.view' => ['notifications', 'View notification delivery logs'],
    ];

    public const SETTINGS = [
        // key => [value, group, type, encrypted, label]
        'referrals.enabled' => [true, 'marketing', 'boolean', false, 'Referrals enabled'],
        'referrals.referrer_reward_paisa' => [10000, 'marketing', 'integer', false, 'Referrer reward (paisa promo)'],
        'referrals.referee_reward_paisa' => [5000, 'marketing', 'integer', false, 'Referee reward (paisa promo)'],
        'referrals.qualifying_event' => ['first_paid', 'marketing', 'string', false, 'Qualifying event: first_paid|recharge|any'],
        'referrals.min_qualifying_paisa' => [10000, 'marketing', 'integer', false, 'Minimum qualifying amount (paisa)'],
        'referrals.max_rewards_per_referrer' => [0, 'marketing', 'integer', false, 'Max rewarded referrals per referrer (0 = unlimited)'],
        'referrals.flag_same_device' => [false, 'marketing', 'boolean', false, 'Flag same-device referrals for review'],
        'membership.enabled' => [true, 'marketing', 'boolean', false, 'Memberships enabled'],
        'support.enabled' => [true, 'marketing', 'boolean', false, 'Support tickets enabled'],
        'notifications.email_enabled' => [false, 'notifications', 'boolean', false, 'Email channel enabled (requires MAIL_* config)'],
        'notifications.sms_enabled' => [false, 'notifications', 'boolean', false, 'SMS channel enabled'],
        'notifications.sms_endpoint' => ['', 'notifications', 'string', false, 'SMS provider HTTP endpoint'],
        'notifications.sms_api_key' => ['', 'notifications', 'string', true, 'SMS provider API key (encrypted)'],
        'notifications.sms_sender' => ['ASKASTRO', 'notifications', 'string', false, 'SMS sender id'],
        'notifications.push_enabled' => [false, 'notifications', 'boolean', false, 'Web push enabled'],
        'notifications.push_vapid_public_key' => ['', 'notifications', 'string', false, 'Web push VAPID public key'],
        'notifications.push_vapid_private_key' => ['', 'notifications', 'string', true, 'Web push VAPID private key (encrypted)'],
        'notifications.push_vapid_subject' => ['', 'notifications', 'string', false, 'Web push VAPID subject (mailto:)'],
        'seo.sitemap_enabled' => [true, 'marketing', 'boolean', false, 'Sitemap enabled'],
    ];

    public function run(): void
    {
        $permissions = [];
        foreach (self::PERMISSIONS as $slug => [$group, $name]) {
            $permissions[$slug] = Permission::query()->updateOrCreate(['slug' => $slug], ['name' => $name, 'group' => $group]);
        }
        $grants = [
            'content_manager' => ['cms.pages.view','cms.pages.update','blog.view','blog.create','blog.update','blog.categories.manage','marketing.banners.manage'],
            'support_agent' => ['support.tickets.view','support.tickets.manage'],
            'finance_manager' => ['analytics.view','marketing.referrals.view','marketing.coupons.manage','notifications.deliveries.view'],
            'admin' => array_keys(self::PERMISSIONS),
            'super_admin' => array_keys(self::PERMISSIONS),
        ];
        foreach ($grants as $roleSlug => $slugs) {
            $role = Role::query()->where('slug', $roleSlug)->first();
            if ($role) $role->permissions()->syncWithoutDetaching(collect($slugs)->map(fn ($s) => $permissions[$s]->id)->all());
        }

        foreach (['marketing' => ['Marketing', 'Referrals, memberships, SEO and support switches.', 160],
                  'notifications' => ['Notifications', 'Email/SMS/push provider configuration. Credentials are encrypted; unconfigured channels are logged as skipped, never fake-sent.', 170]] as $key => [$name, $desc, $sort]) {
            SettingGroup::query()->updateOrCreate(['key' => $key], ['name' => $name, 'description' => $desc, 'sort_order' => $sort]);
        }
        $sort = 0;
        foreach (self::SETTINGS as $key => [$value, $group, $type, $encrypted, $label]) {
            $sort += 10;
            $groupId = SettingGroup::query()->where('key', $group)->value('id');
            $setting = Setting::query()->firstOrCreate(['key' => $key], [
                'value' => Setting::encodeValue($value), 'type' => $type, 'group' => $group,
                'setting_group_id' => $groupId, 'is_public' => false, 'is_encrypted' => $encrypted,
                'label' => $label, 'description' => $label, 'sort_order' => $sort,
            ]);
            $setting->fill(['type' => $type, 'group' => $group, 'setting_group_id' => $groupId,
                'is_encrypted' => $encrypted, 'label' => $label, 'sort_order' => $sort])->save();
        }

        $this->seedPages();
        $this->seedCategoriesAndPlans();
        $this->seedTemplates();
        app(SettingsService::class)->forgetCache();
    }

    private function seedPages(): void
    {
        $draft = "DRAFT — legal review required. This is placeholder policy text prepared for review and is not final legal advice. An administrator must review, edit and publish the approved version before relying on it.\n\n";
        $pages = [
            ['about', 'about', 'About ASK ASTRO', 'हाम्रो बारेमा', 'हमारे बारे में', false,
                "ASK ASTRO is a Nepal-first Vedic astrology consultation marketplace connecting customers with verified astrologers for chat, audio and video consultations, e-Puja services, courses and AstroShop.\n\nAstrology content on this platform is for guidance and entertainment; it does not guarantee outcomes and is not a substitute for medical, legal or financial advice."],
            ['contact', 'contact', 'Contact Us', 'सम्पर्क', 'संपर्क', false,
                "Use the form below to send us a message. Your message is stored as a support ticket and our team replies inside your account (or by email for guests)."],
            ['faq', 'faq', 'Frequently Asked Questions', 'बारम्बार सोधिने प्रश्न', 'अक्सर पूछे जाने वाले प्रश्न', false,
                "Answers to common questions about consultations, wallet, e-Puja, shop and courses."],
            ['terms', 'policy', 'Terms of Service', 'सेवा सर्तहरू', 'सेवा की शर्तें', true,
                $draft."By using ASK ASTRO you agree to use the platform lawfully, keep your account credentials secure, and pay for services through the wallet or approved payment methods. Consultation, e-Puja, shop and course terms shown at purchase time form part of these terms. [Legal review: complete clauses on eligibility, prohibited conduct, liability, governing law and dispute resolution.]"],
            ['privacy', 'policy', 'Privacy Policy', 'गोपनीयता नीति', 'गोपनीयता नीति', true,
                $draft."We collect account, profile, birth-detail and transaction data needed to provide consultations, astrology calculations, orders and courses. Birth details are used for chart calculation; AI features strip direct identifiers before calling a provider. [Legal review: complete clauses on data retention, sharing, user rights and contact for privacy requests.]"],
            ['refund-policy', 'policy', 'Refund Policy', 'फिर्ता नीति', 'धनवापसी नीति', true,
                $draft."Refunds follow the policy shown for each module: consultations, e-Puja bookings, AstroShop orders and courses each publish their cancellation and refund windows. Approved refunds are credited to the ASK ASTRO wallet unless law requires otherwise. [Legal review: confirm windows, exceptions and timelines.]"],
            ['disclaimer', 'policy', 'Disclaimer', 'अस्वीकरण', 'अस्वीकरण', true,
                $draft."Astrology readings, horoscopes, AI guidance and remedies are provided for guidance and entertainment. They are not guaranteed predictions and do not replace professional medical, legal, psychological or financial advice. Gemstone and remedy products make no authenticity or healing claims beyond what is stated on the product page."],
        ];
        foreach ($pages as $i => [$slug, $type, $en, $ne, $hi, $legal, $body]) {
            CmsPage::query()->firstOrCreate(['slug' => $slug], [
                'page_type' => $type, 'title_en' => $en, 'title_ne' => $ne, 'title_hi' => $hi,
                'body_en' => $body, 'status' => 'published', 'is_system' => true,
                'needs_legal_review' => $legal, 'sort_order' => ($i + 1) * 10, 'published_at' => now(),
                'faq_items' => $slug === 'faq' ? [
                    ['question_en' => 'How do I consult an astrologer?', 'question_ne' => 'ज्योतिषीसँग कसरी परामर्श गर्ने?', 'question_hi' => 'ज्योतिषी से परामर्श कैसे करें?',
                     'answer_en' => 'Recharge your wallet, choose a verified astrologer, and start a chat, audio or video consultation. Billing is per minute from your wallet balance.',
                     'answer_ne' => 'वालेट रिचार्ज गर्नुहोस्, प्रमाणित ज्योतिषी छान्नुहोस् र च्याट, अडियो वा भिडियो परामर्श सुरु गर्नुहोस्।',
                     'answer_hi' => 'वॉलेट रिचार्ज करें, सत्यापित ज्योतिषी चुनें और चैट, ऑडियो या वीडियो परामर्श शुरू करें।'],
                    ['question_en' => 'Are readings guaranteed?', 'question_ne' => 'के भविष्यवाणी ग्यारेन्टी छ?', 'question_hi' => 'क्या भविष्यवाणी की गारंटी है?',
                     'answer_en' => 'No. Astrology and AI guidance are for guidance and entertainment and do not guarantee outcomes.',
                     'answer_ne' => 'छैन। ज्योतिष र AI मार्गदर्शन मनोरञ्जनका लागि हो।',
                     'answer_hi' => 'नहीं। ज्योतिष और AI मार्गदर्शन मनोरंजन के लिए है।'],
                    ['question_en' => 'How do refunds work?', 'question_ne' => 'फिर्ता कसरी हुन्छ?', 'question_hi' => 'धनवापसी कैसे होती है?',
                     'answer_en' => 'Each module (consultation, e-Puja, shop, courses) shows its cancellation and refund policy before purchase. Approved refunds go to your wallet.',
                     'answer_ne' => 'प्रत्येक सेवाको फिर्ता नीति खरिदअघि देखाइन्छ।',
                     'answer_hi' => 'प्रत्येक सेवा की धनवापसी नीति खरीद से पहले दिखाई जाती है।'],
                ] : null,
            ]);
        }
    }

    private function seedCategoriesAndPlans(): void
    {
        foreach ([
            ['astrology', 'Astrology', 'ज्योतिष', 'ज्योतिष'],
            ['puja-rituals', 'Puja & Rituals', 'पूजा र अनुष्ठान', 'पूजा और अनुष्ठान'],
            ['vastu', 'Vastu', 'वास्तु', 'वास्तु'],
            ['wellness', 'Wellness', 'स्वास्थ्य', 'कल्याण'],
            ['platform-news', 'Platform News', 'प्लेटफर्म समाचार', 'प्लेटफ़ॉर्म समाचार'],
        ] as $i => [$slug, $en, $ne, $hi]) {
            BlogCategory::query()->firstOrCreate(['slug' => $slug],
                ['name_en' => $en, 'name_ne' => $ne, 'name_hi' => $hi, 'is_active' => true, 'sort_order' => ($i + 1) * 10]);
        }
        foreach ([
            ['general', 'General', 'सामान्य', 'सामान्य', 48],
            ['account', 'Account', 'खाता', 'खाता', 48],
            ['payments', 'Payments & Wallet', 'भुक्तानी र वालेट', 'भुगतान और वॉलेट', 24],
            ['consultations', 'Consultations', 'परामर्श', 'परामर्श', 24],
            ['puja', 'e-Puja', 'ई-पूजा', 'ई-पूजा', 24],
            ['shop', 'AstroShop Orders', 'अर्डर', 'ऑर्डर', 48],
            ['courses', 'Courses', 'पाठ्यक्रम', 'पाठ्यक्रम', 48],
            ['technical', 'Technical', 'प्राविधिक', 'तकनीकी', 48],
        ] as $i => [$slug, $en, $ne, $hi, $sla]) {
            SupportCategory::query()->firstOrCreate(['slug' => $slug],
                ['name_en' => $en, 'name_ne' => $ne, 'name_hi' => $hi, 'sla_hours' => $sla, 'is_active' => true, 'sort_order' => ($i + 1) * 10]);
        }
        // Admin-editable placeholder prices/benefits.
        foreach ([
            ['free', 'free', 'Free', 'निःशुल्क', 'मुफ़्त', 0, 30,
                ['ai_daily_allowance' => null, 'ai_total_allowance' => null, 'consultation_discount_percent' => 0, 'course_discount_percent' => 0, 'shop_discount_percent' => 0, 'free_reports_per_month' => 0], 10],
            ['premium-monthly', 'premium', 'Premium Monthly', 'प्रिमियम मासिक', 'प्रीमियम मासिक', 49900, 30,
                ['ai_daily_allowance' => 20, 'ai_total_allowance' => null, 'consultation_discount_percent' => 10, 'course_discount_percent' => 10, 'shop_discount_percent' => 5, 'free_reports_per_month' => 1], 20],
            ['vip-monthly', 'vip', 'VIP Monthly', 'VIP मासिक', 'VIP मासिक', 99900, 30,
                ['ai_daily_allowance' => 100, 'ai_total_allowance' => null, 'consultation_discount_percent' => 20, 'course_discount_percent' => 20, 'shop_discount_percent' => 10, 'free_reports_per_month' => 3], 30],
        ] as [$slug, $tier, $en, $ne, $hi, $price, $days, $benefits, $sort]) {
            MembershipPlan::query()->firstOrCreate(['slug' => $slug], [
                'tier' => $tier, 'name_en' => $en, 'name_ne' => $ne, 'name_hi' => $hi,
                'description_en' => $tier === 'free' ? 'Basic access for every registered user.' : 'Membership benefits: AI allowance and discounts. Prices are admin-editable.',
                'price_paisa' => $price, 'currency' => 'NPR', 'duration_days' => $days,
                'benefits' => $benefits, 'is_active' => true, 'sort_order' => $sort,
            ]);
        }
    }

    private function seedTemplates(): void
    {
        $templates = [
            'support_ticket_created' => ['Support ticket {{reference}} created', 'Your support ticket {{reference}} has been created. We will reply in your account.'],
            'support_ticket_reply' => ['Reply on ticket {{reference}}', 'Our team replied to your support ticket {{reference}}.'],
            'support_ticket_status' => ['Ticket {{reference}} is now {{status}}', 'Your support ticket {{reference}} status changed to {{status}}.'],
            'membership_expired' => ['Your membership has expired', 'Your {{plan}} membership has expired. Renew from the membership page to restore benefits.'],
            'membership_purchased' => ['Membership active', 'Your {{plan}} membership is now active.'],
            'referral_rewarded' => ['Referral reward credited', 'A referral reward of {{amount}} has been credited to your wallet promo balance.'],
        ];
        foreach ($templates as $key => [$subject, $body]) {
            foreach (['en', 'ne', 'hi'] as $locale) {
                foreach (['mail', 'database', 'sms', 'push'] as $channel) {
                    NotificationTemplate::query()->firstOrCreate(
                        ['key' => $key, 'locale' => $locale, 'channel' => $channel],
                        ['subject' => $subject, 'body' => $body, 'placeholders' => ['reference', 'status', 'plan', 'amount']],
                    );
                }
            }
        }
    }
}
