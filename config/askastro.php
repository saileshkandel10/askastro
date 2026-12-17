<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Supported locales
    |--------------------------------------------------------------------------
    | Nepal first, international later. Every user-facing string must exist in
    | each of these locales (lang/{locale}/app.php and auth.php).
    */
    'locales' => ['en', 'ne', 'hi'],

    'locale_names' => [
        'en' => 'English',
        'ne' => 'नेपाली',
        'hi' => 'हिन्दी',
    ],

    'default_locale' => env('APP_LOCALE', 'en'),
    'default_currency' => env('ASKASTRO_DEFAULT_CURRENCY', 'NPR'),
    'timezone' => env('APP_TIMEZONE', 'Asia/Kathmandu'),

    /*
    | Seeded system role slugs. Roles are database rows (see
    | RolePermissionSeeder, which also reconciles the legacy Phase 1 slugs
    | support -> support_agent and finance -> finance_manager without losing
    | assignments); this list is the canonical set used by middleware,
    | gates, validation and tests.
    */
    'roles' => [
        'super_admin',
        'admin',
        'finance_manager',
        'astrologer',
        'customer',
        'puja_provider',
        'shop_vendor',
        'instructor',
        'support_agent',
        'content_manager',
    ],

    'admin_roles' => ['super_admin', 'admin'],

    /*
    | Canonical permission catalog: slug => [group, name]. Seeded into the
    | permissions table by RolePermissionSeeder; the role => permission
    | matrix lives in that seeder. Authorization checks use the slugs via
    | User::hasPermission(), the `permission:` middleware, policies and
    | Gate abilities of the same name (e.g. $user->can('settings.update')).
    */
    'permissions' => [
        'dashboard.admin.view' => ['dashboard', 'View admin dashboard'],
        'dashboard.view' => ['dashboard', 'View own dashboard'],
        'users.view' => ['users', 'View users'],
        'users.create' => ['users', 'Create users'],
        'users.update' => ['users', 'Update users'],
        'users.delete' => ['users', 'Delete users'],
        'roles.view' => ['roles', 'View roles'],
        'roles.create' => ['roles', 'Create roles'],
        'roles.update' => ['roles', 'Update roles and assign them'],
        'roles.delete' => ['roles', 'Delete roles'],
        'permissions.view' => ['permissions', 'View permissions'],
        'permissions.update' => ['permissions', 'Update role permission matrix'],
        'settings.view' => ['settings', 'View platform settings'],
        'settings.update' => ['settings', 'Update platform settings'],
        'feature-flags.view' => ['feature-flags', 'View feature flags'],
        'feature-flags.create' => ['feature-flags', 'Create feature flags'],
        'feature-flags.update' => ['feature-flags', 'Update feature flags'],
        'feature-flags.delete' => ['feature-flags', 'Delete feature flags'],
        'audit-logs.view' => ['audit-logs', 'View audit logs'],
        'countries.view' => ['countries', 'View countries'],
        'countries.create' => ['countries', 'Create countries'],
        'countries.update' => ['countries', 'Update countries'],
        'countries.delete' => ['countries', 'Delete countries'],
        'currencies.view' => ['currencies', 'View currencies'],
        'currencies.create' => ['currencies', 'Create currencies'],
        'currencies.update' => ['currencies', 'Update currencies'],
        'currencies.delete' => ['currencies', 'Delete currencies'],
        'locales.view' => ['locales', 'View locales'],
        'locales.create' => ['locales', 'Create locales'],
        'locales.update' => ['locales', 'Update locales'],
        'locales.delete' => ['locales', 'Delete locales'],
        'notification-templates.view' => ['notification-templates', 'View notification templates'],
        'notification-templates.create' => ['notification-templates', 'Create notification templates'],
        'notification-templates.update' => ['notification-templates', 'Update notification templates'],
        'notification-templates.delete' => ['notification-templates', 'Delete notification templates'],
        'translations.view' => ['translations', 'View translations'],
        'translations.update' => ['translations', 'Update translations'],
        'astrologers.view' => ['astrologers', 'View astrologer applications'],
        'astrologers.approve' => ['astrologers', 'Approve astrologer applications'],
        'astrologers.reject' => ['astrologers', 'Reject astrologer applications'],
        'astrologers.request-corrections' => ['astrologers', 'Request application corrections'],
        'astrologers.suspend' => ['astrologers', 'Suspend astrologers'],
        'astrologers.reactivate' => ['astrologers', 'Reactivate astrologers'],
        'specializations.manage' => ['astrologers', 'Manage specializations'],
        'pricing.manage' => ['pricing', 'Manage pricing rules'],
        'reviews.moderate' => ['astrologers', 'Moderate astrologer reviews'],
        'finance.view' => ['finance', 'View finance dashboard and transactions'],
        'finance.adjust' => ['finance', 'Adjust wallet balances with reason'],
        'finance.refund' => ['finance', 'Issue payment refunds'],
        'finance.withdrawals.review' => ['finance', 'Review withdrawal requests'],
        'finance.payouts.record' => ['finance', 'Record payouts and mark paid'],
        'finance.reports.export' => ['finance', 'Export finance reports'],
        'finance.commission.manage' => ['finance', 'Manage commission rules'],
        'finance.packages.manage' => ['finance', 'Manage coin packages'],
        'finance.rates.manage' => ['finance', 'Manage currency exchange rates'],
        'finance.payments.verify' => ['finance', 'Verify manual payments'],
        'consultations.view' => ['consultations', 'View consultations'],
        'consultations.manage' => ['consultations', 'Manage consultations (force end / cancel)'],
        'consultations.disputes.resolve' => ['consultations', 'Resolve consultation disputes'],
        'consultations.billing.view' => ['consultations', 'View consultation billing'],
        'consultations.messages.view' => ['consultations', 'View consultation chat messages'],
        'consultations.adjust' => ['consultations', 'Adjust consultation billing / refunds'],
        'profile.view' => ['profile', 'View own profile'],
        'profile.update' => ['profile', 'Update own profile'],
        'astrology.use' => ['astrology', 'Use kundli, matchmaking, panchang and birth profiles'],
        'astrology.admin.view' => ['astrology', 'View astrology provider settings, usage and logs'],
        'astrology.admin.update' => ['astrology', 'Update astrology provider settings and report pricing'],
        'horoscope.view' => ['astrology', 'View editorial horoscope content (admin)'],
        'horoscope.create' => ['astrology', 'Create editorial horoscope content'],
        'horoscope.update' => ['astrology', 'Update editorial horoscope content'],
        'horoscope.delete' => ['astrology', 'Delete editorial horoscope content'],
        'ai.use' => ['ai', 'Use AI Astro chat'],
        'ai.admin.view' => ['ai', 'View AI Astro settings, plans and usage'],
        'ai.admin.update' => ['ai', 'Update AI Astro settings and plans'],
        'live.host' => ['live', 'Schedule and host live streaming sessions'],
        'live.moderate' => ['live', 'Moderate live sessions and chat'],
        'live.admin.view' => ['live', 'View live streaming admin'],
        'live.admin.update' => ['live', 'Manage live sessions and replays'],
        'gifts.admin.view' => ['gifts', 'View gift catalog and transactions'],
        'gifts.admin.update' => ['gifts', 'Manage gift catalog and commission'],
        'stories.create' => ['stories', 'Create astrologer stories'],
        'stories.moderate' => ['stories', 'Moderate astrologer stories'],
        'stories.admin.view' => ['stories', 'View stories admin and Phase 6 reports'],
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
    ],

    /*
    | Fallback values for database-driven settings before seeding. The
    | settings table is the source of truth at runtime; these only cover a
    | fresh install. Commission is a configuration placeholder only in
    | Phase 1 — no financial logic reads it yet.
    */
    'settings_defaults' => [
        'platform.name' => 'ASK ASTRO',
        'platform.default_locale' => 'en',
        'platform.default_currency' => 'NPR',
        'platform.timezone' => 'Asia/Kathmandu',
        'commission.default_percent' => 20,
        'maintenance.enabled' => false,
        'maintenance.message' => '',
        'registration.enabled' => true,
        'general.logo' => '',
        'general.favicon' => '',
        'general.tagline' => '',
        'contact.email' => '',
        'contact.phone' => '',
        'contact.address' => '',
        'localization.date_format' => 'Y-m-d',
        'localization.time_format' => 'H:i',
        'pwa.name' => 'ASK ASTRO',
        'pwa.short_name' => 'ASK ASTRO',
        'pwa.theme_color' => '#11152C',
        'pwa.background_color' => '#F6F1E8',
        'astrologer.agreement_version' => '1.0',
        'astrologer.agreement_text' => '',
        'pricing.min_rate_paisa' => 100,
        'pricing.max_rate_paisa' => 100000,
        'pricing.default_chat_paisa' => 2000,
        'pricing.default_audio_paisa' => 3000,
        'pricing.default_video_paisa' => 4000,
        'finance.coin_value_paisa' => 100,
        'finance.promo_first' => true,
        'finance.settlement_days' => 3,
        'finance.hold_expiry_minutes' => 1440,
        'finance.payment_expiry_minutes' => 30,
        'finance.min_recharge_paisa' => 1000,
        'finance.max_recharge_paisa' => 10000000,
        'finance.min_withdrawal_paisa' => 50000,
        'finance.invoice_prefix' => 'AA',
        'consultation.billing_interval_seconds' => 60,
        'consultation.minimum_duration_seconds' => 60,
        'consultation.grace_seconds' => 30,
        'consultation.initial_reserve_minutes' => 5,
        'consultation.low_balance_warning_minutes' => 2,
        'consultation.free_intro_enabled' => false,
        'consultation.free_intro_minutes' => 3,
        'consultation.free_intro_once_per_pair' => true,
        'consultation.request_expiry_seconds' => 120,
        'consultation.connecting_timeout_seconds' => 120,
        'consultation.heartbeat_timeout_seconds' => 90,
        'consultation.max_session_minutes' => 120,
        'consultation.agora_app_id' => '',
        'consultation.agora_token_ttl_seconds' => 3600,
        'consultation.chat_attachments_max_kb' => 5120,
        'consultation.scheduled_start_window_minutes' => 15,
        'astrology.provider' => 'builtin',
        'astrology.ayanamsa' => 'lahiri',
        'astrology.chart_style' => 'north',
        'astrology.cache_ttl_minutes' => 1440,
        'astrology.fallback_to_builtin' => false,
        'astrology.kundli_price_paisa' => 0,
        'astrology.matchmaking_price_paisa' => 0,
        'astrology.report_template' => 'standard',
        'astrology.vedicastroapi_base_url' => 'https://api.vedicastroapi.com/v3-json',
        'ai.enabled' => false,
        'ai.provider' => 'openai_compatible',
        'ai.base_url' => 'https://api.openai.com/v1',
        'ai.model' => 'gpt-4o-mini',
        'ai.temperature' => 0.7,
        'ai.max_tokens' => 800,
        'ai.max_message_chars' => 2000,
        'ai.daily_cap' => 50,
        'ai.price_per_message_paisa' => 500,
        'ai.free_daily_allowance' => 3,
        'ai.subscription_enabled' => true,
        'ai.cost_per_1k_tokens_paisa' => 0,
        'gifts.commission_percent' => 20,
        'puja.enabled' => true,
        'puja.auto_assign' => false,
        'puja.booking_lead_hours' => 12,
        'puja.max_advance_days' => 90,
        'puja.cancel_full_refund_hours' => 72,
        'puja.cancel_partial_refund_hours' => 24,
        'puja.cancel_partial_refund_percent' => 50,
        'puja.dispute_window_hours' => 72,
        'puja.terms_version' => '1.0',
        'puja.terms_text' => '',
        'shop.enabled' => true,
        'shop.cod_enabled' => true,
        'shop.commission_percent' => 10,
        'shop.shipping_flat_paisa' => 15000,
        'shop.shipping_free_above_paisa' => 0,
        'shop.shipping_zone_rates' => [],
        'shop.reservation_minutes' => 60,
        'shop.return_window_days' => 7,
        'shop.earning_settlement_days' => 7,
        'shop.terms_version' => '1.0',
        'shop.terms_text' => '',
    ],

    /* Version recorded with terms/privacy consent rows. */
    'consent_version' => env('ASKASTRO_CONSENT_VERSION', '1.0'),

    /*
    | OTP providers: setting otp.provider names a key here; the class must
    | implement App\Modules\Identity\Contracts\OtpProvider and is built
    | with the encrypted otp.api_key / otp.sender_id settings. Empty until a
    | real SMS provider is integrated — OTP endpoints then return 503.
    */
    'otp_providers' => [
        // 'sparrow_sms' => \App\Modules\Identity\Services\SparrowSmsOtpProvider::class,
    ],

    /*
    | Social login providers. 'adapter' must implement
    | App\Modules\Identity\Contracts\SocialProvider; credentials come from
    | config/services.php env (GOOGLE_CLIENT_ID...) or encrypted settings
    | social.{provider}_client_id / _client_secret. No adapter/credentials
    | (the default) = no buttons and 503 routes. No fake flows.
    */
    'social' => [
        'providers' => [
            'google' => ['adapter' => null],
            'facebook' => ['adapter' => null],
        ],
    ],
];
