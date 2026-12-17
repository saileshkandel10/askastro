<?php

use App\Http\Controllers\Admin\GiftAdminController;
use App\Http\Controllers\Admin\LiveAdminController;
use App\Http\Controllers\Admin\Phase6ReportsController;
use App\Http\Controllers\Admin\StoryAdminController;
use App\Http\Controllers\Live\GiftController;
use App\Http\Controllers\Live\LiveController;
use App\Http\Controllers\Stories\StoryController;
use App\Http\Controllers\Web\Admin\AiAdminController;
use App\Http\Controllers\Web\Admin\AstrologerAdminController;
use App\Http\Controllers\Web\Admin\AstrologyAdminController;
use App\Http\Controllers\Web\Admin\AuditLogController;
use App\Http\Controllers\Web\Admin\ConsultationController as AdminConsultationController;
use App\Http\Controllers\Web\Admin\CountryController;
use App\Http\Controllers\Web\Admin\CurrencyController;
use App\Http\Controllers\Web\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Web\Admin\FeatureFlagController;
use App\Http\Controllers\Web\Admin\FinanceController as AdminFinanceController;
use App\Http\Controllers\Web\Admin\HoroscopeAdminController;
use App\Http\Controllers\Web\Admin\LocaleController as AdminLocaleController;
use App\Http\Controllers\Web\Admin\NotificationTemplateController;
use App\Http\Controllers\Web\Admin\PermissionController;
use App\Http\Controllers\Web\Admin\ProfileController as AdminProfileController;
use App\Http\Controllers\Web\Admin\RoleController;
use App\Http\Controllers\Web\Admin\SettingsController;
use App\Http\Controllers\Web\Admin\TranslationController;
use App\Http\Controllers\Web\Admin\UserController;
use App\Http\Controllers\Web\Ai\AiAstroController;
use App\Http\Controllers\Web\Astrologer\ApplicationController as AstrologerApplicationController;
use App\Http\Controllers\Web\Astrologer\AreaController as AstrologerAreaController;
use App\Http\Controllers\Web\Astrology\BirthProfileController;
use App\Http\Controllers\Web\Astrology\HoroscopeController;
use App\Http\Controllers\Web\Astrology\KundliController;
use App\Http\Controllers\Web\Astrology\MatchmakingController;
use App\Http\Controllers\Web\Astrology\PanchangController;
use App\Http\Controllers\Web\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Web\Auth\EmailVerificationController;
use App\Http\Controllers\Web\Auth\OtpController;
use App\Http\Controllers\Web\Auth\PasswordResetController;
use App\Http\Controllers\Web\Auth\RegisteredUserController;
use App\Http\Controllers\Web\Auth\SocialLoginController;
use App\Http\Controllers\Web\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Web\Profile\SecurityController;
use App\Http\Controllers\Web\Consultations\ChatController as ConsultationChatController;
use App\Http\Controllers\Web\Consultations\ConsultationController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\Finance\EarningsController;
use App\Http\Controllers\Web\Finance\WalletController;
use App\Http\Controllers\Web\HomeController;
use App\Http\Controllers\Web\LocaleController;
use App\Http\Controllers\Web\ManifestController;
use App\Http\Controllers\Web\MarketplaceController;
use App\Http\Controllers\Web\Profile\DeviceController;
use App\Http\Controllers\Web\Profile\ProfileController;
use App\Http\Controllers\Web\Puja\AdminPujaController;
use App\Http\Controllers\Web\Puja\PujaBookingController;
use App\Http\Controllers\Web\Puja\PujaController;
use App\Http\Controllers\Web\Puja\PujaProviderController;
use App\Http\Controllers\Web\Shop\AdminShopController;
use App\Http\Controllers\Web\Shop\ShopController;
use App\Http\Controllers\Web\Shop\ShopOrderController;
use App\Http\Controllers\Web\Courses\AdminCourseController;
use App\Http\Controllers\Web\Courses\CourseController;
use App\Http\Controllers\Web\Courses\InstructorController;
use App\Http\Controllers\Web\Courses\LearningController;
use App\Http\Controllers\Web\Shop\ShopVendorController;
use App\Http\Controllers\Web\Phase10\AccountController as Phase10AccountController;
use App\Http\Controllers\Web\Phase10\AdminController as Phase10AdminController;
use App\Http\Controllers\Web\Phase10\PublicController as Phase10PublicController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', HomeController::class)->name('home');

// Public astrologer marketplace (approved + active + visible only).
Route::get('/astrologers', [MarketplaceController::class, 'index'])->name('astrologers.index');
Route::get('/astrologers/{slug}', [MarketplaceController::class, 'show'])->name('astrologers.show');

// Phase 5 public astrology: calculated panchang/muhurat + editorial horoscope.
Route::get('/panchang', [PanchangController::class, 'index'])->name('panchang.index');
Route::get('/muhurat', [PanchangController::class, 'index'])->name('muhurat.index');
Route::get('/horoscope', [HoroscopeController::class, 'index'])->name('horoscope.index');
Route::get('/horoscope/{period}/{sign}', [HoroscopeController::class, 'show'])->name('horoscope.show');

// AI Astro (Phase 6): public landing; chat needs auth + ai.use.
Route::get('/ai-astro', [AiAstroController::class, 'index'])->name('ai.index');

// Phase 6 live streaming: public listing/room (guest-viewable).
Route::get('/live', [LiveController::class, 'index'])->name('live.index');
Route::get('/gifts', [GiftController::class, 'catalog'])->name('gifts.catalog');
Route::post('/live/{live}/join', [LiveController::class, 'join'])->whereNumber('live')->middleware('throttle:120,1')->name('live.join');
Route::post('/live/{live}/heartbeat', [LiveController::class, 'heartbeat'])->whereNumber('live')->middleware('throttle:120,1')->name('live.heartbeat');
Route::post('/live/{live}/leave', [LiveController::class, 'leave'])->whereNumber('live')->name('live.leave');
Route::post('/live/{live}/token', [LiveController::class, 'token'])->whereNumber('live')->middleware('throttle:60,1')->name('live.token');
Route::get('/live/{live}/state', [LiveController::class, 'state'])->whereNumber('live')->name('live.state');
Route::get('/live/{live}/messages', [LiveController::class, 'messages'])->whereNumber('live')->name('live.messages.index');
Route::get('/live/{live}/replay', [LiveController::class, 'replay'])->whereNumber('live')->name('live.replay');
Route::get('/live/{live}', [LiveController::class, 'show'])->whereNumber('live')->name('live.show');

// Phase 6 astrologer stories (approved + unexpired only).
Route::get('/stories', [StoryController::class, 'index'])->name('stories.index');
Route::get('/stories/rail', [StoryController::class, 'rail'])->name('stories.rail');
Route::get('/stories/{story}', [StoryController::class, 'show'])->name('stories.show');
Route::post('/stories/{story}/view', [StoryController::class, 'view'])
    ->middleware('throttle:120,1')->name('stories.view');

// Phase 7 e-Puja marketplace: public catalog (active services only).
Route::get('/e-puja', [PujaController::class, 'index'])->name('puja.index');
Route::get('/e-puja/{slug}', [PujaController::class, 'show'])
    ->where('slug', '(?!bookings$|provider$)[a-z0-9-]+')->name('puja.show');

// Phase 8 AstroShop: public catalog + guest cart (server-side, token cookie).
Route::get('/shop', [ShopController::class, 'index'])->name('shop.index');
Route::get('/shop/cart', [ShopController::class, 'cart'])->name('shop.cart');
Route::post('/shop/cart/items', [ShopController::class, 'addCartItem'])->middleware('throttle:60,1')->name('shop.cart.items.store');
Route::put('/shop/cart/items', [ShopController::class, 'updateCartItem'])->middleware('throttle:60,1')->name('shop.cart.items.update');
Route::delete('/shop/cart/items/{variant}', [ShopController::class, 'removeCartItem'])->whereNumber('variant')->name('shop.cart.items.destroy');
Route::post('/shop/cart/coupon', [ShopController::class, 'applyCoupon'])->middleware('throttle:20,1')->name('shop.cart.coupon');
Route::get('/shop/{slug}', [ShopController::class, 'show'])
    ->where('slug', '(?!cart$|checkout$|orders$|vendor$|wishlist$)[a-z0-9-]+')->name('shop.show');


// Phase 9 Courses/LMS: public catalog, certificate verification, signed lesson files.
Route::get('/courses', [CourseController::class, 'index'])->name('courses.index');
Route::get('/courses/certificates/verify/{code}', [CourseController::class, 'verifyCertificate'])->name('courses.certificates.verify');
Route::get('/courses/lessons/{lesson}/file', [CourseController::class, 'lessonFile'])
    ->whereNumber('lesson')->middleware('signed')->name('courses.lessons.file');
Route::get('/courses/{slug}', [CourseController::class, 'show'])
    ->where('slug', '(?!my-learning$|instructor$|learn$|certificates$|lessons$)[a-z0-9-]+')->name('courses.show');


// Phase 10 CMS/blog/SEO/marketing/support (public).
Route::get('/sitemap.xml', [Phase10PublicController::class, 'sitemap'])->name('seo.sitemap');
Route::get('/robots.txt', [Phase10PublicController::class, 'robots'])->name('seo.robots');
Route::get('/blog', [Phase10PublicController::class, 'blogIndex'])->name('blog.index');
Route::get('/blog/feed.xml', [Phase10PublicController::class, 'blogFeed'])->name('blog.feed');
Route::get('/blog/{slug}', [Phase10PublicController::class, 'blogShow'])->where('slug', '[a-z0-9-]+')->name('blog.show');
Route::get('/membership', [Phase10PublicController::class, 'membershipPage'])->name('membership.index');
Route::post('/contact', [Phase10PublicController::class, 'contactStore'])->middleware('throttle:10,1')->name('contact.store');
foreach (['about','contact','faq','terms','privacy','refund-policy','disclaimer'] as $cmsSlug) {
    Route::get('/'.$cmsSlug, [Phase10PublicController::class, 'page'])->defaults('slug', $cmsSlug)->name('cms.'.$cmsSlug);
}
Route::get('/pages/{slug}', [Phase10PublicController::class, 'page'])->where('slug', '[a-z0-9-]+')->name('cms.page');

// Payment provider browser return: signature + status lookup decide credit.
Route::get('/payments/return/{provider}', [WalletController::class, 'paymentReturn'])->name('payments.return');

Route::post('/locale', [LocaleController::class, 'update'])->name('locale.update');

Route::get('/offline', fn () => Inertia::render('Offline'))->name('offline');

// Dynamic PWA manifest from settings (replaces the static file).
Route::get('/manifest.webmanifest', ManifestController::class)->name('manifest');

Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:auth');
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:auth');

    Route::get('/forgot-password', [PasswordResetController::class, 'request'])
        ->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])
        ->middleware('throttle:password-reset')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'reset'])
        ->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])
        ->middleware('throttle:password-reset')->name('password.update');

    // OTP login page: 503 until a real provider is configured + flag on.
    Route::get('/login/otp', [OtpController::class, 'create'])->name('otp.login');

    // Phase 11 MFA login challenge (pending user in session).
    Route::get('/login/two-factor', [TwoFactorChallengeController::class, 'create'])
        ->name('two-factor.challenge');
    Route::post('/login/two-factor', [TwoFactorChallengeController::class, 'store'])
        ->middleware('throttle:two-factor')->name('two-factor.verify');

    // Social login: 503 until adapter + credentials configured + flag on.
    Route::get('/auth/social/{provider}/redirect', [SocialLoginController::class, 'redirect'])
        ->name('social.redirect');
    Route::get('/auth/social/{provider}/callback', [SocialLoginController::class, 'callback'])
        ->name('social.callback');
});

// OTP request/verify also serve signed-in phone verification.
Route::post('/login/otp/request', [OtpController::class, 'request'])
    ->middleware('throttle:otp')->name('otp.request');
Route::post('/login/otp/verify', [OtpController::class, 'verify'])
    ->middleware('throttle:otp')->name('otp.verify');

// Signed email verification link (works signed-in or signed-out).
Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware(['signed', 'throttle:verification'])
    ->name('verification.verify');

Route::middleware('auth')->group(function () {
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])
        ->name('verification.notice');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:verification')->name('verification.send');
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    // Everything below additionally requires a verified email only when
    // the email_verification_required flag is enabled (default off).
    Route::middleware('email.verified')->group(function () {
        Route::get('/dashboard', DashboardController::class)->name('dashboard');
        // Phase 10 account: membership, referrals, support, notifications.
        Route::post('/membership/purchase', [Phase10AccountController::class, 'purchaseMembership'])->middleware('throttle:30,1')->name('membership.purchase');
        Route::post('/membership/{uuid}/cancel', [Phase10AccountController::class, 'cancelMembership'])->name('membership.cancel');
        Route::post('/coupons/quote', [Phase10AccountController::class, 'couponQuote'])->middleware('throttle:20,1')->name('coupons.quote');
        Route::get('/referrals', [Phase10AccountController::class, 'referralsPage'])->name('referrals.index');
        Route::get('/support', [Phase10AccountController::class, 'supportIndex'])->name('support.index');
        Route::post('/support', [Phase10AccountController::class, 'supportStore'])->middleware('throttle:20,1')->name('support.store');
        Route::get('/support/{uuid}', [Phase10AccountController::class, 'supportShow'])->name('support.show');
        Route::post('/support/{uuid}/reply', [Phase10AccountController::class, 'supportReply'])->middleware('throttle:30,1')->name('support.reply');
        Route::post('/support/{uuid}/rate', [Phase10AccountController::class, 'supportRate'])->name('support.rate');
        Route::get('/support/attachments/{attachment}', [Phase10AccountController::class, 'supportAttachment'])->whereNumber('attachment')->name('support.attachment');
        Route::get('/notifications', [Phase10AccountController::class, 'notificationPrefs'])->name('notifications.index');
        Route::put('/notifications/preferences', [Phase10AccountController::class, 'updateNotificationPrefs'])->name('notifications.preferences');
        Route::post('/notifications/push-subscribe', [Phase10AccountController::class, 'pushSubscribe'])->middleware('throttle:30,1')->name('notifications.push');
        Route::post('/notifications/push-unsubscribe', [Phase10AccountController::class, 'pushUnsubscribe'])->middleware('throttle:30,1')->name('notifications.push.unsubscribe');
        Route::post('/notifications/{id}/read', [Phase10AccountController::class, 'markNotificationRead'])->name('notifications.read');


        Route::prefix('profile')->name('profile.')->group(function () {
            Route::get('/', [ProfileController::class, 'show'])->name('show');
            Route::put('/', [ProfileController::class, 'update'])->name('update');
            Route::post('/avatar', [ProfileController::class, 'updateAvatar'])->name('avatar');
            Route::put('/password', [ProfileController::class, 'updatePassword'])->name('password');
            Route::get('/addresses', [ProfileController::class, 'addresses'])->name('addresses.index');
            Route::post('/addresses', [ProfileController::class, 'storeAddress'])->name('addresses.store');
            Route::put('/addresses/{address}', [ProfileController::class, 'updateAddress'])->name('addresses.update');
            Route::delete('/addresses/{address}', [ProfileController::class, 'destroyAddress'])->name('addresses.destroy');
            Route::put('/consents', [ProfileController::class, 'updateConsents'])->name('consents.update');

            Route::get('/security', [SecurityController::class, 'show'])->name('security');
            Route::post('/security/mfa/enroll', [SecurityController::class, 'enroll'])
                ->middleware('throttle:two-factor')->name('security.mfa.enroll');
            Route::post('/security/mfa/confirm', [SecurityController::class, 'confirm'])
                ->middleware('throttle:two-factor')->name('security.mfa.confirm');
            Route::post('/security/mfa/disable', [SecurityController::class, 'disable'])
                ->middleware('throttle:two-factor')->name('security.mfa.disable');
            Route::post('/security/mfa/recovery-codes', [SecurityController::class, 'regenerateRecoveryCodes'])
                ->middleware('throttle:two-factor')->name('security.mfa.recovery');

            Route::get('/devices', [DeviceController::class, 'index'])->name('devices');
            Route::delete('/devices/{device}', [DeviceController::class, 'destroy'])->name('devices.destroy');
            Route::post('/devices/logout-others', [DeviceController::class, 'logoutOthers'])
                ->name('devices.logout-others');
            Route::delete('/tokens/{token}', [DeviceController::class, 'destroyToken'])
                ->name('tokens.destroy');
        });

        Route::post('/astrologers/{slug}/favorite', [MarketplaceController::class, 'toggleFavorite'])
            ->name('astrologers.favorite');
        Route::get('/favorites', [MarketplaceController::class, 'favorites'])->name('favorites');

        // Consultations (Phase 4): customer history/workspace + lifecycle,
        // chat/call XHR endpoints. Astrologer incoming list lives under
        // /astrologer/consultations; accept/reject share these routes.
        Route::prefix('consultations')->name('consultations.')->group(function () {
            Route::get('/', [ConsultationController::class, 'index'])->name('index');
            Route::post('/', [ConsultationController::class, 'store'])->middleware('throttle:30,1')->name('store');
            Route::get('/{uuid}', [ConsultationController::class, 'show'])->name('show');
            Route::get('/{uuid}/state', [ConsultationController::class, 'state'])->name('state');
            Route::post('/{uuid}/accept', [ConsultationController::class, 'accept'])->name('accept');
            Route::post('/{uuid}/reject', [ConsultationController::class, 'reject'])->name('reject');
            Route::post('/{uuid}/cancel', [ConsultationController::class, 'cancel'])->name('cancel');
            Route::post('/{uuid}/connect', [ConsultationController::class, 'connect'])->name('connect');
            Route::post('/{uuid}/activate', [ConsultationController::class, 'activate'])->name('activate');
            Route::post('/{uuid}/end', [ConsultationController::class, 'end'])->name('end');
            Route::post('/{uuid}/heartbeat', [ConsultationController::class, 'heartbeat'])->middleware('throttle:120,1')->name('heartbeat');
            Route::post('/{uuid}/review', [ConsultationController::class, 'review'])->name('review');
            Route::post('/{uuid}/dispute', [ConsultationController::class, 'dispute'])->name('dispute');
            Route::get('/{uuid}/messages', [ConsultationChatController::class, 'messages'])->name('messages.index');
            Route::post('/{uuid}/messages', [ConsultationChatController::class, 'storeMessage'])->middleware('throttle:120,1')->name('messages.store');
            Route::post('/{uuid}/messages/read', [ConsultationChatController::class, 'markRead'])->name('messages.read');
            Route::post('/{uuid}/messages/delivered', [ConsultationChatController::class, 'markDelivered'])->name('messages.delivered');
            Route::post('/{uuid}/attachments', [ConsultationChatController::class, 'storeAttachment'])->middleware('throttle:60,1')->name('attachments.store');
            Route::get('/{uuid}/attachments/{attachment}/download', [ConsultationChatController::class, 'downloadAttachment'])->name('attachments.download');
            Route::post('/{uuid}/rtc-token', [ConsultationChatController::class, 'rtcToken'])->middleware('throttle:60,1')->name('rtc-token');
            Route::post('/{uuid}/call-events', [ConsultationChatController::class, 'callEvent'])->middleware('throttle:120,1')->name('call-events.store');
        });

        // Wallet / payments (Phase 3 financial engine)
        Route::get('/wallet', [WalletController::class, 'index'])->name('wallet.index');
        Route::post('/wallet/recharge', [WalletController::class, 'recharge'])->middleware('throttle:60,1')->name('wallet.recharge');
        Route::post('/wallet/payments/{uuid}/manual-proof', [WalletController::class, 'manualProof'])->name('wallet.manual-proof');
        Route::post('/wallet/coins/redeem', [WalletController::class, 'redeemCoins'])->name('wallet.coins.redeem');
        Route::get('/wallet/invoices/{number}', [WalletController::class, 'invoice'])->name('wallet.invoice');

        // Vedic astrology (Phase 5): birth profiles, kundli, matchmaking.
        Route::middleware('permission:astrology.use')->group(function () {
            Route::get('/birth-profiles', [BirthProfileController::class, 'index'])->name('birth-profiles.index');
            Route::post('/birth-profiles', [BirthProfileController::class, 'store'])->name('birth-profiles.store');
            Route::put('/birth-profiles/{birthProfile}', [BirthProfileController::class, 'update'])->name('birth-profiles.update');
            Route::delete('/birth-profiles/{birthProfile}', [BirthProfileController::class, 'destroy'])->name('birth-profiles.destroy');

            Route::get('/kundli', [KundliController::class, 'index'])->name('kundli.index');
            Route::post('/kundli', [KundliController::class, 'store'])->middleware('throttle:30,1')->name('kundli.store');
            Route::get('/kundli/{uuid}', [KundliController::class, 'show'])->name('kundli.show');
            Route::get('/kundli/{uuid}/pdf', [KundliController::class, 'pdf'])->name('kundli.pdf');

            Route::get('/matchmaking', [MatchmakingController::class, 'index'])->name('matchmaking.index');
            Route::post('/matchmaking', [MatchmakingController::class, 'store'])->middleware('throttle:30,1')->name('matchmaking.store');
            Route::get('/matchmaking/{uuid}', [MatchmakingController::class, 'show'])->name('matchmaking.show');
            Route::get('/matchmaking/{uuid}/pdf', [MatchmakingController::class, 'pdf'])->name('matchmaking.pdf');
        });

        // AI Astro chat (Phase 6). Send endpoints are rate-limited;
        // the server-side daily cap (ai.daily_cap) also applies.
        Route::middleware('permission:ai.use')->prefix('ai-astro')->name('ai.')->group(function () {
            Route::post('/conversations', [AiAstroController::class, 'storeConversation'])->middleware('throttle:30,1')->name('conversations.store');
            Route::get('/conversations/{uuid}', [AiAstroController::class, 'showConversation'])->name('conversations.show');
            Route::delete('/conversations/{uuid}', [AiAstroController::class, 'destroyConversation'])->name('conversations.destroy');
            Route::post('/conversations/{uuid}/messages', [AiAstroController::class, 'send'])->middleware('throttle:30,1')->name('messages.store');
            Route::post('/conversations/{uuid}/stream', [AiAstroController::class, 'stream'])->middleware('throttle:30,1')->name('messages.stream');
            Route::post('/messages/{message}/feedback', [AiAstroController::class, 'feedback'])->name('messages.feedback');
            Route::get('/usage', [AiAstroController::class, 'usage'])->name('usage');
            Route::post('/subscribe', [AiAstroController::class, 'subscribe'])->middleware('throttle:10,1')->name('subscribe');
        });

        // Phase 6 live hosting, chat, gifts (auth-only).
        Route::get('/live/create', [LiveController::class, 'create'])->middleware('permission:live.host')->name('live.create');
        Route::post('/live', [LiveController::class, 'store'])->middleware('permission:live.host')->name('live.store');
        Route::get('/live/manage', [LiveController::class, 'manage'])->middleware('permission:live.host')->name('live.manage');
        Route::put('/live/{live}', [LiveController::class, 'update'])->whereNumber('live')->name('live.update');
        Route::post('/live/{live}/go-live', [LiveController::class, 'goLive'])->whereNumber('live')->name('live.go-live');
        Route::post('/live/{live}/end', [LiveController::class, 'end'])->whereNumber('live')->name('live.end');
        Route::post('/live/{live}/cancel', [LiveController::class, 'cancel'])->whereNumber('live')->name('live.cancel');
        Route::post('/live/{live}/slow-mode', [LiveController::class, 'slowMode'])->whereNumber('live')->name('live.slow-mode');
        Route::post('/live/{live}/replay', [LiveController::class, 'attachReplay'])->whereNumber('live')->name('live.replay.attach');
        Route::post('/live/{live}/messages', [LiveController::class, 'storeMessage'])->whereNumber('live')->middleware('throttle:120,1')->name('live.messages.store');
        Route::delete('/live/{live}/messages/{message}', [LiveController::class, 'deleteMessage'])->whereNumber(['live', 'message'])->name('live.messages.destroy');
        Route::post('/live/{live}/restrict', [LiveController::class, 'restrict'])->whereNumber('live')->name('live.restrict');
        Route::post('/live/{live}/unrestrict', [LiveController::class, 'unrestrict'])->whereNumber('live')->name('live.unrestrict');
        Route::post('/live/{live}/gifts', [LiveController::class, 'sendGift'])->whereNumber('live')->middleware('throttle:60,1')->name('live.gifts.send');
        Route::post('/astrologers/{slug}/gifts', [GiftController::class, 'sendToProfile'])->middleware('throttle:60,1')->name('astrologers.gifts.send');
        Route::get('/gifts/history', [GiftController::class, 'history'])->name('gifts.history');

        Route::post('/stories/{story}/react', [StoryController::class, 'react'])
            ->middleware('throttle:60,1')->name('stories.react');

        // Phase 7 e-Puja: customer bookings + provider application/dashboard.
        Route::middleware('permission:puja.book')->prefix('e-puja/bookings')->name('puja.bookings.')->group(function () {
            Route::get('/', [PujaBookingController::class, 'index'])->name('index');
            Route::post('/', [PujaBookingController::class, 'store'])->middleware('throttle:30,1')->name('store');
            Route::get('/{uuid}', [PujaBookingController::class, 'show'])->name('show');
            Route::post('/{uuid}/pay', [PujaBookingController::class, 'pay'])->middleware('throttle:30,1')->name('pay');
            Route::post('/{uuid}/cancel', [PujaBookingController::class, 'cancel'])->name('cancel');
            Route::post('/{uuid}/confirm', [PujaBookingController::class, 'confirm'])->name('confirm');
            Route::post('/{uuid}/dispute', [PujaBookingController::class, 'dispute'])->name('dispute');
        });
        Route::prefix('e-puja/provider')->name('puja.provider.')->group(function () {
            Route::get('/apply', [PujaProviderController::class, 'apply'])->name('apply');
            Route::put('/apply', [PujaProviderController::class, 'updateApplication'])->name('apply.update');
            Route::post('/apply/submit', [PujaProviderController::class, 'submitApplication'])->name('apply.submit');
            Route::post('/apply/documents', [PujaProviderController::class, 'storeDocument'])->name('documents.store');
            Route::delete('/apply/documents/{document}', [PujaProviderController::class, 'destroyDocument'])->whereNumber('document')->name('documents.destroy');
            Route::get('/apply/documents/{document}/download', [PujaProviderController::class, 'downloadDocument'])->whereNumber('document')->name('documents.download');
            Route::get('/', [PujaProviderController::class, 'dashboard'])->middleware('permission:puja.provider.operate')->name('dashboard');
            Route::put('/availability', [PujaProviderController::class, 'updateAvailability'])->middleware('permission:puja.provider.operate')->name('availability.update');
            Route::post('/bookings/{uuid}/accept', [PujaProviderController::class, 'accept'])->middleware('permission:puja.provider.operate')->name('bookings.accept');
            Route::post('/bookings/{uuid}/decline', [PujaProviderController::class, 'decline'])->middleware('permission:puja.provider.operate')->name('bookings.decline');
            Route::post('/bookings/{uuid}/start', [PujaProviderController::class, 'start'])->middleware('permission:puja.provider.operate')->name('bookings.start');
            Route::post('/bookings/{uuid}/evidence', [PujaProviderController::class, 'storeEvidence'])->middleware('permission:puja.provider.operate')->name('bookings.evidence');
            Route::post('/bookings/{uuid}/complete', [PujaProviderController::class, 'complete'])->middleware('permission:puja.provider.operate')->name('bookings.complete');
            Route::get('/bookings/{uuid}/evidence/{evidence}/download', [PujaProviderController::class, 'downloadEvidence'])->whereNumber('evidence')->name('bookings.evidence.download');
        });

// Phase 8 AstroShop: checkout, orders, wishlist, vendor area.
        Route::middleware('permission:shop.buy')->group(function () {
            Route::get('/shop/checkout', [ShopController::class, 'checkout'])->name('shop.checkout');
            Route::post('/shop/checkout', [ShopOrderController::class, 'store'])->middleware('throttle:30,1')->name('shop.checkout.store');
            Route::post('/shop/cart/merge', [ShopController::class, 'mergeCart'])->name('shop.cart.merge');
            Route::get('/shop/wishlist', [ShopController::class, 'wishlist'])->name('shop.wishlist');
            Route::post('/shop/wishlist/{product}', [ShopController::class, 'toggleWishlist'])->whereNumber('product')->name('shop.wishlist.toggle');
            Route::prefix('shop/orders')->name('shop.orders.')->group(function () {
                Route::get('/', [ShopOrderController::class, 'index'])->name('index');
                Route::get('/{uuid}', [ShopOrderController::class, 'show'])->name('show');
                Route::post('/{uuid}/pay', [ShopOrderController::class, 'pay'])->middleware('throttle:30,1')->name('pay');
                Route::post('/{uuid}/cancel', [ShopOrderController::class, 'cancel'])->name('cancel');
                Route::post('/{uuid}/return', [ShopOrderController::class, 'requestReturn'])->name('return');
                Route::get('/{uuid}/invoice', [ShopOrderController::class, 'invoice'])->name('invoice');
            });
        });
        Route::prefix('shop/vendor')->name('shop.vendor.')->group(function () {
            Route::get('/apply', [ShopVendorController::class, 'apply'])->name('apply');
            Route::put('/apply', [ShopVendorController::class, 'updateApplication'])->name('apply.update');
            Route::post('/apply/submit', [ShopVendorController::class, 'submitApplication'])->name('apply.submit');
            Route::post('/apply/documents', [ShopVendorController::class, 'storeDocument'])->name('documents.store');
            Route::delete('/apply/documents/{document}', [ShopVendorController::class, 'destroyDocument'])->whereNumber('document')->name('documents.destroy');
            Route::get('/apply/documents/{document}/download', [ShopVendorController::class, 'downloadDocument'])->whereNumber('document')->name('documents.download');
            Route::middleware('permission:shop.vendor.operate')->group(function () {
                Route::get('/', [ShopVendorController::class, 'dashboard'])->name('dashboard');
                Route::post('/products', [ShopVendorController::class, 'storeProduct'])->name('products.store');
                Route::put('/products/{product}', [ShopVendorController::class, 'updateProduct'])->whereNumber('product')->name('products.update');
                Route::post('/products/{product}/transition', [ShopVendorController::class, 'transitionProduct'])->whereNumber('product')->name('products.transition');
                Route::post('/products/{product}/images', [ShopVendorController::class, 'storeImage'])->whereNumber('product')->name('products.images.store');
                Route::delete('/products/{product}/images/{image}', [ShopVendorController::class, 'destroyImage'])->whereNumber(['product', 'image'])->name('products.images.destroy');
                Route::put('/variants/{variant}/inventory', [ShopVendorController::class, 'adjustInventory'])->whereNumber('variant')->name('variants.inventory');
                Route::post('/sub-orders/{uuid}/transition', [ShopVendorController::class, 'transitionSubOrder'])->name('sub-orders.transition');
                Route::post('/sub-orders/{uuid}/collect-cod', [ShopVendorController::class, 'collectCod'])->name('sub-orders.collect-cod');
                Route::post('/payout-methods', [ShopVendorController::class, 'storePayoutMethod'])->name('payout-methods.store');
                Route::post('/withdraw', [ShopVendorController::class, 'withdraw'])->name('withdraw');
            });
        });


        // Phase 9 Courses: student learning + instructor area.
        Route::middleware('permission:courses.learn')->group(function () {
            Route::post('/courses/{slug}/enroll', [LearningController::class, 'enroll'])->middleware('throttle:30,1')->name('courses.enroll');
            Route::get('/courses/my-learning', [LearningController::class, 'myLearning'])->name('courses.my-learning');
            Route::get('/courses/learn/{slug}', [LearningController::class, 'learn'])->name('courses.learn');
            Route::post('/courses/lessons/{lesson}/progress', [LearningController::class, 'progress'])->whereNumber('lesson')->middleware('throttle:120,1')->name('courses.lessons.progress');
            Route::post('/courses/lessons/{lesson}/quiz-attempt', [LearningController::class, 'attemptQuiz'])->whereNumber('lesson')->middleware('throttle:30,1')->name('courses.lessons.quiz-attempt');
            Route::post('/courses/lessons/{lesson}/assignment', [LearningController::class, 'submitAssignment'])->whereNumber('lesson')->middleware('throttle:30,1')->name('courses.lessons.assignment');
            Route::post('/courses/{slug}/review', [LearningController::class, 'review'])->name('courses.review');
            Route::post('/courses/enrollments/{uuid}/refund', [LearningController::class, 'refund'])->name('courses.enrollments.refund');
            Route::get('/courses/certificates/{uuid}/pdf', [LearningController::class, 'certificatePdf'])->name('courses.certificates.pdf');
        });
        Route::prefix('courses/instructor')->name('courses.instructor.')->group(function () {
            Route::get('/apply', [InstructorController::class, 'apply'])->name('apply');
            Route::put('/apply', [InstructorController::class, 'updateApplication'])->name('apply.update');
            Route::post('/apply/submit', [InstructorController::class, 'submitApplication'])->name('apply.submit');
            Route::post('/apply/documents', [InstructorController::class, 'storeDocument'])->name('documents.store');
            Route::delete('/apply/documents/{document}', [InstructorController::class, 'destroyDocument'])->whereNumber('document')->name('documents.destroy');
            Route::get('/apply/documents/{document}/download', [InstructorController::class, 'downloadDocument'])->whereNumber('document')->name('documents.download');
            Route::middleware('permission:courses.instructor.operate')->group(function () {
                Route::get('/', [InstructorController::class, 'dashboard'])->name('dashboard');
                Route::post('/courses', [InstructorController::class, 'storeCourse'])->name('courses.store');
                Route::put('/courses/{course}', [InstructorController::class, 'updateCourse'])->whereNumber('course')->name('courses.update');
                Route::post('/courses/{course}/thumbnail', [InstructorController::class, 'uploadThumbnail'])->whereNumber('course')->name('courses.thumbnail');
                Route::post('/courses/{course}/trailer', [InstructorController::class, 'uploadTrailer'])->whereNumber('course')->name('courses.trailer');
                Route::post('/courses/{course}/transition', [InstructorController::class, 'transitionCourse'])->whereNumber('course')->name('courses.transition');
                Route::post('/courses/{course}/sections', [InstructorController::class, 'storeSection'])->whereNumber('course')->name('sections.store');
                Route::put('/sections/{section}', [InstructorController::class, 'updateSection'])->whereNumber('section')->name('sections.update');
                Route::delete('/sections/{section}', [InstructorController::class, 'destroySection'])->whereNumber('section')->name('sections.destroy');
                Route::post('/courses/{course}/lessons', [InstructorController::class, 'storeLesson'])->whereNumber('course')->name('lessons.store');
                Route::put('/lessons/{lesson}', [InstructorController::class, 'updateLesson'])->whereNumber('lesson')->name('lessons.update');
                Route::delete('/lessons/{lesson}', [InstructorController::class, 'destroyLesson'])->whereNumber('lesson')->name('lessons.destroy');
                Route::post('/submissions/{uuid}/grade', [InstructorController::class, 'gradeSubmission'])->name('submissions.grade');
                Route::get('/submissions/{uuid}/file', [InstructorController::class, 'downloadSubmissionFile'])->name('submissions.file');
                Route::post('/payout-methods', [InstructorController::class, 'storePayoutMethod'])->name('payout-methods.store');
                Route::post('/withdraw', [InstructorController::class, 'withdraw'])->name('withdraw');
            });
        });

        // Astrologer onboarding (any signed-in user may apply; the
        // astrologer role is granted on admin approval only).
        Route::prefix('astrologer')->name('astrologer.')->group(function () {
            Route::get('/apply', [AstrologerApplicationController::class, 'show'])->name('apply');
            Route::put('/apply', [AstrologerApplicationController::class, 'update'])->name('apply.update');
            Route::post('/apply/submit', [AstrologerApplicationController::class, 'submit'])->name('apply.submit');
            Route::post('/apply/documents', [AstrologerApplicationController::class, 'storeDocument'])->name('documents.store');
            Route::delete('/apply/documents/{document}', [AstrologerApplicationController::class, 'destroyDocument'])->name('documents.destroy');
            Route::get('/apply/documents/{document}/download', [AstrologerApplicationController::class, 'downloadDocument'])->name('documents.download');

            // Approved-astrologer area (controller also checks approval).
            Route::get('/dashboard', [AstrologerAreaController::class, 'dashboard'])->name('dashboard');
            Route::get('/availability', [AstrologerAreaController::class, 'availability'])->name('availability');
            Route::put('/availability', [AstrologerAreaController::class, 'updateAvailability'])->name('availability.update');
            Route::get('/pricing', [AstrologerAreaController::class, 'pricing'])->name('pricing');
            Route::put('/pricing', [AstrologerAreaController::class, 'updatePricing'])->name('pricing.update');
            Route::post('/online-status', [AstrologerAreaController::class, 'setOnlineStatus'])->name('online-status');
            Route::get('/history', [AstrologerAreaController::class, 'history'])->name('history');
            Route::post('/history/{reservation}/cancel', [AstrologerAreaController::class, 'cancelReservation'])->name('history.cancel');
            Route::get('/reviews', [AstrologerAreaController::class, 'reviews'])->name('reviews');
            Route::get('/notifications', [AstrologerAreaController::class, 'notifications'])->name('notifications');
            Route::post('/notifications/read', [AstrologerAreaController::class, 'markNotificationsRead'])->name('notifications.read');
            Route::get('/earnings', [EarningsController::class, 'index'])->name('earnings');
            Route::post('/earnings/payout-methods', [EarningsController::class, 'storePayoutMethod'])->name('earnings.payout-methods.store');
            Route::post('/earnings/withdraw', [EarningsController::class, 'withdraw'])->name('earnings.withdraw');
            Route::get('/consultations', [ConsultationController::class, 'astrologerIndex'])->name('consultations.index');
            Route::get('/stories', [StoryController::class, 'mine'])
                ->middleware('permission:stories.create')->name('stories.index');
            Route::post('/stories', [StoryController::class, 'store'])
                ->middleware(['permission:stories.create', 'throttle:30,1'])->name('stories.store');
            Route::delete('/stories/{story}', [StoryController::class, 'destroy'])
                ->middleware('permission:stories.create')->name('stories.destroy');
        });

        // Permission-based admin area: staff roles holding
        // dashboard.admin.view (finance/support/content) can enter;
        // each route keeps its own granular permission.
        Route::middleware(['permission:dashboard.admin.view', 'mfa.enrolled'])
            ->prefix('admin')->name('admin.')->group(function () {
                Route::get('/', AdminDashboardController::class)->name('dashboard');

                // Users
                Route::get('/users', [UserController::class, 'index'])
                    ->middleware('permission:users.view')->name('users.index');
                Route::get('/users/create', [UserController::class, 'create'])
                    ->middleware('permission:users.create')->name('users.create');
                Route::post('/users', [UserController::class, 'store'])
                    ->middleware('permission:users.create')->name('users.store');
                Route::get('/users/{user}', [UserController::class, 'show'])
                    ->middleware('permission:users.view')->name('users.show');
                Route::get('/users/{user}/edit', [UserController::class, 'edit'])
                    ->middleware('permission:users.update')->name('users.edit');
                Route::put('/users/{user}', [UserController::class, 'update'])
                    ->middleware('permission:users.update')->name('users.update');
                Route::delete('/users/{user}', [UserController::class, 'destroy'])
                    ->middleware('permission:users.delete')->name('users.destroy');

                // Roles & permissions
                Route::get('/roles', [RoleController::class, 'index'])
                    ->middleware('permission:roles.view')->name('roles.index');
                Route::get('/roles/create', [RoleController::class, 'create'])
                    ->middleware('permission:roles.create')->name('roles.create');
                Route::post('/roles', [RoleController::class, 'store'])
                    ->middleware('permission:roles.create')->name('roles.store');
                Route::get('/roles/{role}', [RoleController::class, 'show'])
                    ->middleware('permission:roles.view')->name('roles.show');
                Route::get('/roles/{role}/edit', [RoleController::class, 'edit'])
                    ->middleware('permission:roles.update')->name('roles.edit');
                Route::put('/roles/{role}', [RoleController::class, 'update'])
                    ->middleware('permission:roles.update')->name('roles.update');
                Route::delete('/roles/{role}', [RoleController::class, 'destroy'])
                    ->middleware('permission:roles.delete')->name('roles.destroy');

                Route::get('/permissions', [PermissionController::class, 'index'])
                    ->middleware('permission:permissions.view')->name('permissions.index');
                Route::get('/permissions/{permission}/edit', [PermissionController::class, 'edit'])
                    ->middleware('permission:permissions.update')->name('permissions.edit');
                Route::put('/permissions/{permission}', [PermissionController::class, 'update'])
                    ->middleware('permission:permissions.update')->name('permissions.update');

                // Reference data: countries / currencies / locales
                foreach ([
                    ['countries', CountryController::class, 'country'],
                    ['currencies', CurrencyController::class, 'currency'],
                    ['locales', AdminLocaleController::class, 'locale'],
                ] as [$resource, $controller, $param]) {
                    Route::get("/{$resource}", [$controller, 'index'])
                        ->middleware("permission:{$resource}.view")->name("{$resource}.index");
                    Route::get("/{$resource}/create", [$controller, 'create'])
                        ->middleware("permission:{$resource}.create")->name("{$resource}.create");
                    Route::post("/{$resource}", [$controller, 'store'])
                        ->middleware("permission:{$resource}.create")->name("{$resource}.store");
                    Route::get("/{$resource}/{{$param}}/edit", [$controller, 'edit'])
                        ->middleware("permission:{$resource}.update")->name("{$resource}.edit");
                    Route::put("/{$resource}/{{$param}}", [$controller, 'update'])
                        ->middleware("permission:{$resource}.update")->name("{$resource}.update");
                    Route::delete("/{$resource}/{{$param}}", [$controller, 'destroy'])
                        ->middleware("permission:{$resource}.delete")->name("{$resource}.destroy");
                    if ($resource !== 'countries') {
                        Route::post("/{$resource}/{{$param}}/set-default", [$controller, 'setDefault'])
                            ->middleware("permission:{$resource}.update")->name("{$resource}.set-default");
                    }
                }

                // Configuration center
                Route::get('/settings', [SettingsController::class, 'index'])
                    ->middleware('permission:settings.view')->name('settings.index');
                Route::put('/settings', [SettingsController::class, 'update'])
                    ->middleware('permission:settings.update')->name('settings.update');
                // POST alias for multipart logo/favicon uploads.
                Route::post('/settings', [SettingsController::class, 'update'])
                    ->middleware('permission:settings.update')->name('settings.update.post');

                // Feature flags
                Route::get('/feature-flags', [FeatureFlagController::class, 'index'])
                    ->middleware('permission:feature-flags.view')->name('feature-flags.index');
                Route::get('/feature-flags/create', [FeatureFlagController::class, 'create'])
                    ->middleware('permission:feature-flags.create')->name('feature-flags.create');
                Route::post('/feature-flags', [FeatureFlagController::class, 'store'])
                    ->middleware('permission:feature-flags.create')->name('feature-flags.store');
                Route::get('/feature-flags/{featureFlag}/edit', [FeatureFlagController::class, 'edit'])
                    ->middleware('permission:feature-flags.update')->name('feature-flags.edit');
                Route::put('/feature-flags/{featureFlag}', [FeatureFlagController::class, 'update'])
                    ->middleware('permission:feature-flags.update')->name('feature-flags.update');
                Route::post('/feature-flags/{featureFlag}/toggle', [FeatureFlagController::class, 'toggle'])
                    ->middleware('permission:feature-flags.update')->name('feature-flags.toggle');
                Route::delete('/feature-flags/{featureFlag}', [FeatureFlagController::class, 'destroy'])
                    ->middleware('permission:feature-flags.delete')->name('feature-flags.destroy');

                // Audit logs (read-only)
                Route::get('/audit-logs', [AuditLogController::class, 'index'])
                    ->middleware('permission:audit-logs.view')->name('audit-logs.index');
                Route::get('/audit-logs/{auditLog}', [AuditLogController::class, 'show'])
                    ->middleware('permission:audit-logs.view')->name('audit-logs.show');

                // Notification templates
                Route::get('/notification-templates', [NotificationTemplateController::class, 'index'])
                    ->middleware('permission:notification-templates.view')->name('notification-templates.index');
                Route::get('/notification-templates/create', [NotificationTemplateController::class, 'create'])
                    ->middleware('permission:notification-templates.create')->name('notification-templates.create');
                Route::post('/notification-templates', [NotificationTemplateController::class, 'store'])
                    ->middleware('permission:notification-templates.create')->name('notification-templates.store');
                Route::get('/notification-templates/{notificationTemplate}/edit', [NotificationTemplateController::class, 'edit'])
                    ->middleware('permission:notification-templates.update')->name('notification-templates.edit');
                Route::put('/notification-templates/{notificationTemplate}', [NotificationTemplateController::class, 'update'])
                    ->middleware('permission:notification-templates.update')->name('notification-templates.update');
                Route::delete('/notification-templates/{notificationTemplate}', [NotificationTemplateController::class, 'destroy'])
                    ->middleware('permission:notification-templates.delete')->name('notification-templates.destroy');

                // Translations (DB overrides over lang files)
                Route::get('/translations', [TranslationController::class, 'index'])
                    ->middleware('permission:translations.view')->name('translations.index');
                Route::put('/translations', [TranslationController::class, 'update'])
                    ->middleware('permission:translations.update')->name('translations.update');
                Route::delete('/translations', [TranslationController::class, 'destroy'])
                    ->middleware('permission:translations.update')->name('translations.destroy');

                // Astrologer verification + marketplace admin
                Route::get('/astrologers', [AstrologerAdminController::class, 'index'])
                    ->middleware('permission:astrologers.view')->name('astrologers.index');
                Route::get('/astrologers/{astrologer}', [AstrologerAdminController::class, 'show'])
                    ->middleware('permission:astrologers.view')->name('astrologers.show');
                Route::get('/astrologer-documents/{document}', [AstrologerAdminController::class, 'document'])
                    ->middleware('permission:astrologers.view')->name('astrologer-documents.show');
                Route::post('/astrologers/{astrologer}/approve', [AstrologerAdminController::class, 'approve'])
                    ->middleware('permission:astrologers.approve')->name('astrologers.approve');
                Route::post('/astrologers/{astrologer}/reject', [AstrologerAdminController::class, 'reject'])
                    ->middleware('permission:astrologers.reject')->name('astrologers.reject');
                Route::post('/astrologers/{astrologer}/request-corrections', [AstrologerAdminController::class, 'requestCorrections'])
                    ->middleware('permission:astrologers.request-corrections')->name('astrologers.request-corrections');
                Route::post('/astrologers/{astrologer}/suspend', [AstrologerAdminController::class, 'suspend'])
                    ->middleware('permission:astrologers.suspend')->name('astrologers.suspend');
                Route::post('/astrologers/{astrologer}/reactivate', [AstrologerAdminController::class, 'reactivate'])
                    ->middleware('permission:astrologers.reactivate')->name('astrologers.reactivate');
                Route::get('/specializations', [AstrologerAdminController::class, 'specializations'])
                    ->middleware('permission:specializations.manage')->name('specializations.index');
                Route::post('/specializations', [AstrologerAdminController::class, 'storeSpecialization'])
                    ->middleware('permission:specializations.manage')->name('specializations.store');
                Route::put('/specializations/{specialization}', [AstrologerAdminController::class, 'updateSpecialization'])
                    ->middleware('permission:specializations.manage')->name('specializations.update');
                Route::delete('/specializations/{specialization}', [AstrologerAdminController::class, 'destroySpecialization'])
                    ->middleware('permission:specializations.manage')->name('specializations.destroy');
                Route::get('/pricing-rules', [AstrologerAdminController::class, 'pricingRules'])
                    ->middleware('permission:pricing.manage')->name('pricing-rules.index');
                Route::post('/pricing-rules', [AstrologerAdminController::class, 'storePricingRule'])
                    ->middleware('permission:pricing.manage')->name('pricing-rules.store');
                Route::put('/pricing-rules/{pricingRule}', [AstrologerAdminController::class, 'updatePricingRule'])
                    ->middleware('permission:pricing.manage')->name('pricing-rules.update');
                Route::delete('/pricing-rules/{pricingRule}', [AstrologerAdminController::class, 'destroyPricingRule'])
                    ->middleware('permission:pricing.manage')->name('pricing-rules.destroy');

                // Finance (Phase 3): dashboard, withdrawals, refunds, config
                Route::prefix('finance')->name('finance.')->group(function () {
                    Route::get('/', [AdminFinanceController::class, 'index'])->middleware('permission:finance.view')->name('index');
                    Route::get('/export/transactions', [AdminFinanceController::class, 'exportTransactions'])->middleware('permission:finance.reports.export')->name('export.transactions');
                    Route::get('/export/withdrawals', [AdminFinanceController::class, 'exportWithdrawals'])->middleware('permission:finance.reports.export')->name('export.withdrawals');
                    Route::post('/withdrawals/{uuid}/approve', [AdminFinanceController::class, 'approveWithdrawal'])->middleware('permission:finance.withdrawals.review')->name('withdrawals.approve');
                    Route::post('/withdrawals/{uuid}/reject', [AdminFinanceController::class, 'rejectWithdrawal'])->middleware('permission:finance.withdrawals.review')->name('withdrawals.reject');
                    Route::post('/withdrawals/{uuid}/mark-paid', [AdminFinanceController::class, 'markPaid'])->middleware('permission:finance.payouts.record')->name('withdrawals.mark-paid');
                    Route::post('/payments/{uuid}/refund', [AdminFinanceController::class, 'refund'])->middleware('permission:finance.refund')->name('payments.refund');
                    Route::post('/payments/{uuid}/verify-manual', [AdminFinanceController::class, 'verifyManual'])->middleware('permission:finance.payments.verify')->name('payments.verify-manual');
                    Route::get('/payments/{uuid}/proof', [AdminFinanceController::class, 'manualProof'])->middleware('permission:finance.payments.verify')->name('payments.proof');
                    Route::post('/adjust', [AdminFinanceController::class, 'adjust'])->middleware('permission:finance.adjust')->name('adjust');
                    Route::post('/commission-rules', [AdminFinanceController::class, 'storeCommissionRule'])->middleware('permission:finance.commission.manage')->name('commission-rules.store');
                    Route::delete('/commission-rules/{rule}', [AdminFinanceController::class, 'destroyCommissionRule'])->middleware('permission:finance.commission.manage')->name('commission-rules.destroy');
                    Route::post('/packages', [AdminFinanceController::class, 'storePackage'])->middleware('permission:finance.packages.manage')->name('packages.store');
                    Route::delete('/packages/{package}', [AdminFinanceController::class, 'destroyPackage'])->middleware('permission:finance.packages.manage')->name('packages.destroy');
                    Route::post('/rates', [AdminFinanceController::class, 'storeRate'])->middleware('permission:finance.rates.manage')->name('rates.store');
                });

                // Consultations admin (Phase 4)
                Route::prefix('consultations')->name('consultations.')->group(function () {
                    Route::get('/', [AdminConsultationController::class, 'index'])
                        ->middleware('permission:consultations.view,consultations.manage')->name('index');
                    Route::get('/disputes', [AdminConsultationController::class, 'disputes'])
                        ->middleware('permission:consultations.view,consultations.manage')->name('disputes.index');
                    Route::post('/disputes/{dispute}/resolve', [AdminConsultationController::class, 'resolveDispute'])
                        ->middleware('permission:consultations.disputes.resolve,consultations.manage')->name('disputes.resolve');
                    Route::get('/report', [AdminConsultationController::class, 'report'])
                        ->middleware('permission:consultations.billing.view,consultations.manage')->name('report');
                    Route::get('/{uuid}', [AdminConsultationController::class, 'show'])
                        ->middleware('permission:consultations.view,consultations.manage')->name('show');
                    Route::post('/{uuid}/adjust', [AdminConsultationController::class, 'adjust'])
                        ->middleware('permission:consultations.adjust')->name('adjust');
                });

                // Astrology engine admin (Phase 5)
                Route::get('/astrology', [AstrologyAdminController::class, 'index'])
                    ->middleware('permission:astrology.admin.view')->name('astrology.index');
                Route::put('/astrology/settings', [AstrologyAdminController::class, 'updateSettings'])
                    ->middleware('permission:astrology.admin.update')->name('astrology.settings.update');
                Route::get('/horoscope', [HoroscopeAdminController::class, 'index'])
                    ->middleware('permission:horoscope.view')->name('horoscope.index');
                Route::post('/horoscope', [HoroscopeAdminController::class, 'store'])
                    ->middleware('permission:horoscope.create')->name('horoscope.store');
                Route::put('/horoscope/{horoscope}', [HoroscopeAdminController::class, 'update'])
                    ->middleware('permission:horoscope.update')->name('horoscope.update');
                Route::delete('/horoscope/{horoscope}', [HoroscopeAdminController::class, 'destroy'])
                    ->middleware('permission:horoscope.delete')->name('horoscope.destroy');

                // AI Astro admin (Phase 6)
                Route::get('/ai', [AiAdminController::class, 'index'])
                    ->middleware('permission:ai.admin.view')->name('ai.index');
                Route::put('/ai/settings', [AiAdminController::class, 'updateSettings'])
                    ->middleware('permission:ai.admin.update')->name('ai.settings.update');
                Route::post('/ai/plans', [AiAdminController::class, 'storePlan'])
                    ->middleware('permission:ai.admin.update')->name('ai.plans.store');
                Route::put('/ai/plans/{plan}', [AiAdminController::class, 'updatePlan'])
                    ->middleware('permission:ai.admin.update')->name('ai.plans.update');
                Route::delete('/ai/plans/{plan}', [AiAdminController::class, 'destroyPlan'])
                    ->middleware('permission:ai.admin.update')->name('ai.plans.destroy');

                // Phase 6 live + gifts admin.
                Route::get('/live', [LiveAdminController::class, 'index'])
                    ->middleware('permission:live.admin.view,live.moderate')->name('live.index');
                Route::get('/live/{live}', [LiveAdminController::class, 'show'])->whereNumber('live')
                    ->middleware('permission:live.admin.view,live.moderate')->name('live.show');
                Route::post('/live/{live}/force-end', [LiveAdminController::class, 'forceEnd'])->whereNumber('live')
                    ->middleware('permission:live.admin.update,live.moderate')->name('live.force-end');
                Route::post('/live/{live}/cancel', [LiveAdminController::class, 'cancel'])->whereNumber('live')
                    ->middleware('permission:live.admin.update,live.moderate')->name('live.cancel');
                Route::delete('/live/{live}/messages/{message}', [LiveAdminController::class, 'deleteMessage'])->whereNumber(['live', 'message'])
                    ->middleware('permission:live.admin.update,live.moderate')->name('live.messages.destroy');
                Route::post('/live/{live}/replay', [LiveAdminController::class, 'attachReplay'])->whereNumber('live')
                    ->middleware('permission:live.admin.update')->name('live.replay.attach');
                Route::get('/gifts', [GiftAdminController::class, 'index'])
                    ->middleware('permission:gifts.admin.view')->name('gifts.index');
                Route::post('/gifts', [GiftAdminController::class, 'store'])
                    ->middleware('permission:gifts.admin.update')->name('gifts.store');
                Route::put('/gifts/commission', [GiftAdminController::class, 'updateCommission'])
                    ->middleware('permission:gifts.admin.update')->name('gifts.commission');
                Route::put('/gifts/{gift}', [GiftAdminController::class, 'update'])->whereNumber('gift')
                    ->middleware('permission:gifts.admin.update')->name('gifts.update');
                Route::delete('/gifts/{gift}', [GiftAdminController::class, 'destroy'])->whereNumber('gift')
                    ->middleware('permission:gifts.admin.update')->name('gifts.destroy');

                Route::get('/stories', [StoryAdminController::class, 'index'])
                    ->middleware('permission:stories.admin.view')->name('stories.index');
                Route::post('/stories/{story}/approve', [StoryAdminController::class, 'approve'])
                    ->middleware('permission:stories.moderate')->name('stories.approve');
                Route::post('/stories/{story}/reject', [StoryAdminController::class, 'reject'])
                    ->middleware('permission:stories.moderate')->name('stories.reject');
                Route::post('/stories/{story}/remove', [StoryAdminController::class, 'remove'])
                    ->middleware('permission:stories.moderate')->name('stories.remove');

                // Phase 7 e-Puja admin.
                Route::prefix('puja')->name('puja.')->group(function () {
                    Route::get('/', [AdminPujaController::class, 'index'])
                        ->middleware('permission:puja.bookings.view')->name('index');
                    Route::get('/catalog', [AdminPujaController::class, 'catalog'])
                        ->middleware('permission:puja.catalog.manage')->name('catalog');
                    Route::post('/categories', [AdminPujaController::class, 'storeCategory'])
                        ->middleware('permission:puja.catalog.manage')->name('categories.store');
                    Route::put('/categories/{category}', [AdminPujaController::class, 'updateCategory'])->whereNumber('category')
                        ->middleware('permission:puja.catalog.manage')->name('categories.update');
                    Route::delete('/categories/{category}', [AdminPujaController::class, 'destroyCategory'])->whereNumber('category')
                        ->middleware('permission:puja.catalog.manage')->name('categories.destroy');
                    Route::post('/services', [AdminPujaController::class, 'storeService'])
                        ->middleware('permission:puja.catalog.manage')->name('services.store');
                    Route::put('/services/{service}', [AdminPujaController::class, 'updateService'])->whereNumber('service')
                        ->middleware('permission:puja.catalog.manage')->name('services.update');
                    Route::delete('/services/{service}', [AdminPujaController::class, 'destroyService'])->whereNumber('service')
                        ->middleware('permission:puja.catalog.manage')->name('services.destroy');
                    Route::post('/services/{service}/packages', [AdminPujaController::class, 'storePackage'])->whereNumber('service')
                        ->middleware('permission:puja.catalog.manage')->name('packages.store');
                    Route::put('/packages/{package}', [AdminPujaController::class, 'updatePackage'])->whereNumber('package')
                        ->middleware('permission:puja.catalog.manage')->name('packages.update');
                    Route::delete('/packages/{package}', [AdminPujaController::class, 'destroyPackage'])->whereNumber('package')
                        ->middleware('permission:puja.catalog.manage')->name('packages.destroy');
                    Route::post('/services/{service}/addons', [AdminPujaController::class, 'storeAddon'])->whereNumber('service')
                        ->middleware('permission:puja.catalog.manage')->name('addons.store');
                    Route::put('/addons/{addon}', [AdminPujaController::class, 'updateAddon'])->whereNumber('addon')
                        ->middleware('permission:puja.catalog.manage')->name('addons.update');
                    Route::delete('/addons/{addon}', [AdminPujaController::class, 'destroyAddon'])->whereNumber('addon')
                        ->middleware('permission:puja.catalog.manage')->name('addons.destroy');
                    Route::get('/providers', [AdminPujaController::class, 'providers'])
                        ->middleware('permission:puja.providers.view')->name('providers');
                    Route::post('/providers/{provider}/review', [AdminPujaController::class, 'reviewProvider'])->whereNumber('provider')
                        ->middleware('permission:puja.providers.review')->name('providers.review');
                    Route::post('/bookings/{uuid}/assign', [AdminPujaController::class, 'assign'])
                        ->middleware('permission:puja.bookings.manage')->name('bookings.assign');
                    Route::post('/bookings/{uuid}/auto-assign', [AdminPujaController::class, 'autoAssign'])
                        ->middleware('permission:puja.bookings.manage')->name('bookings.auto-assign');
                    Route::post('/bookings/{uuid}/start', [AdminPujaController::class, 'start'])
                        ->middleware('permission:puja.bookings.manage')->name('bookings.start');
                    Route::post('/bookings/{uuid}/cancel', [AdminPujaController::class, 'cancel'])
                        ->middleware('permission:puja.bookings.manage')->name('bookings.cancel');
                    Route::post('/bookings/{uuid}/refund', [AdminPujaController::class, 'refund'])
                        ->middleware('permission:puja.refunds.manage')->name('bookings.refund');
                    Route::post('/bookings/{uuid}/resolve-dispute', [AdminPujaController::class, 'resolveDispute'])
                        ->middleware('permission:puja.disputes.resolve')->name('bookings.resolve-dispute');
                });

// Phase 8 AstroShop admin.
                Route::prefix('shop')->name('shop.')->group(function () {
                    Route::get('/', [AdminShopController::class, 'index'])
                        ->middleware('permission:shop.reports.view')->name('index');
                    Route::get('/vendors', [AdminShopController::class, 'vendors'])
                        ->middleware('permission:shop.vendors.view')->name('vendors');
                    Route::post('/vendors/{vendor}/review', [AdminShopController::class, 'reviewVendor'])->whereNumber('vendor')
                        ->middleware('permission:shop.vendors.review')->name('vendors.review');
                    Route::put('/vendors/{vendor}/commission', [AdminShopController::class, 'vendorCommission'])->whereNumber('vendor')
                        ->middleware('permission:shop.settings.manage')->name('vendors.commission');
                    Route::get('/products', [AdminShopController::class, 'products'])
                        ->middleware('permission:shop.catalog.manage')->name('products');
                    Route::post('/products/{product}/moderate', [AdminShopController::class, 'moderateProduct'])->whereNumber('product')
                        ->middleware('permission:shop.catalog.manage')->name('products.moderate');
                    Route::post('/categories', [AdminShopController::class, 'storeCategory'])
                        ->middleware('permission:shop.catalog.manage')->name('categories.store');
                    Route::put('/categories/{category}', [AdminShopController::class, 'updateCategory'])->whereNumber('category')
                        ->middleware('permission:shop.catalog.manage')->name('categories.update');
                    Route::delete('/categories/{category}', [AdminShopController::class, 'destroyCategory'])->whereNumber('category')
                        ->middleware('permission:shop.catalog.manage')->name('categories.destroy');
                    Route::get('/orders', [AdminShopController::class, 'orders'])
                        ->middleware('permission:shop.orders.view')->name('orders');
                    Route::post('/sub-orders/{uuid}/transition', [AdminShopController::class, 'transitionSubOrder'])
                        ->middleware('permission:shop.orders.manage')->name('sub-orders.transition');
                    Route::post('/orders/{uuid}/cancel', [AdminShopController::class, 'cancelOrder'])
                        ->middleware('permission:shop.orders.manage')->name('orders.cancel');
                    Route::post('/orders/{uuid}/refund', [AdminShopController::class, 'refundOrder'])
                        ->middleware('permission:shop.refunds.manage')->name('orders.refund');
                    Route::post('/orders/{uuid}/collect-cod', [AdminShopController::class, 'collectCod'])
                        ->middleware('permission:shop.orders.manage')->name('orders.collect-cod');
                    Route::post('/returns/{return}/review', [AdminShopController::class, 'reviewReturn'])->whereNumber('return')
                        ->middleware('permission:shop.returns.manage')->name('returns.review');
                    Route::post('/coupons', [AdminShopController::class, 'storeCoupon'])
                        ->middleware('permission:shop.coupons.manage')->name('coupons.store');
                    Route::put('/coupons/{coupon}', [AdminShopController::class, 'updateCoupon'])->whereNumber('coupon')
                        ->middleware('permission:shop.coupons.manage')->name('coupons.update');
                    Route::delete('/coupons/{coupon}', [AdminShopController::class, 'destroyCoupon'])->whereNumber('coupon')
                        ->middleware('permission:shop.coupons.manage')->name('coupons.destroy');
                    Route::put('/settings', [AdminShopController::class, 'updateSettings'])
                        ->middleware('permission:shop.settings.manage')->name('settings.update');
                    Route::put('/variants/{variant}/inventory', [AdminShopController::class, 'adjustInventory'])->whereNumber('variant')
                        ->middleware('permission:shop.orders.manage')->name('variants.inventory');
                });


                // Phase 9 Courses admin.
                Route::prefix('courses')->name('courses.')->group(function () {
                    Route::get('/', [AdminCourseController::class, 'index'])
                        ->middleware('permission:courses.reports.view')->name('index');
                    Route::get('/instructors', [AdminCourseController::class, 'instructors'])
                        ->middleware('permission:courses.instructors.view')->name('instructors');
                    Route::post('/instructors/{instructor}/review', [AdminCourseController::class, 'reviewInstructor'])->whereNumber('instructor')
                        ->middleware('permission:courses.instructors.review')->name('instructors.review');
                    Route::put('/instructors/{instructor}/commission', [AdminCourseController::class, 'instructorCommission'])->whereNumber('instructor')
                        ->middleware('permission:courses.settings.manage')->name('instructors.commission');
                    Route::post('/courses/{course}/review', [AdminCourseController::class, 'reviewCourse'])->whereNumber('course')
                        ->middleware('permission:courses.catalog.manage')->name('courses.review');
                    Route::post('/categories', [AdminCourseController::class, 'storeCategory'])
                        ->middleware('permission:courses.catalog.manage')->name('categories.store');
                    Route::put('/categories/{category}', [AdminCourseController::class, 'updateCategory'])->whereNumber('category')
                        ->middleware('permission:courses.catalog.manage')->name('categories.update');
                    Route::delete('/categories/{category}', [AdminCourseController::class, 'destroyCategory'])->whereNumber('category')
                        ->middleware('permission:courses.catalog.manage')->name('categories.destroy');
                    Route::post('/enrollments/{uuid}/refund', [AdminCourseController::class, 'refundEnrollment'])
                        ->middleware('permission:courses.refunds.manage')->name('enrollments.refund');
                    Route::post('/reviews/{review}/moderate', [AdminCourseController::class, 'moderateReview'])->whereNumber('review')
                        ->middleware('permission:courses.reviews.moderate')->name('reviews.moderate');
                    Route::put('/settings', [AdminCourseController::class, 'updateSettings'])
                        ->middleware('permission:courses.settings.manage')->name('settings.update');
                });


                // Phase 10 admin: CMS/blog/banners/marketing/support/analytics.
                Route::get('/cms/pages', [Phase10AdminController::class, 'pages'])->middleware('permission:cms.pages.view')->name('cms.pages');
                Route::post('/cms/pages', [Phase10AdminController::class, 'storePage'])->middleware('permission:cms.pages.update')->name('cms.pages.store');
                Route::put('/cms/pages/{page}', [Phase10AdminController::class, 'updatePage'])->whereNumber('page')->middleware('permission:cms.pages.update')->name('cms.pages.update');
                Route::post('/cms/pages/{page}/publish', [Phase10AdminController::class, 'publishPage'])->whereNumber('page')->middleware('permission:cms.publish')->name('cms.pages.publish');
                Route::post('/cms/pages/{page}/unpublish', [Phase10AdminController::class, 'unpublishPage'])->whereNumber('page')->middleware('permission:cms.publish')->name('cms.pages.unpublish');
                Route::delete('/cms/pages/{page}', [Phase10AdminController::class, 'destroyPage'])->whereNumber('page')->middleware('permission:cms.publish')->name('cms.pages.destroy');
                Route::get('/blog', [Phase10AdminController::class, 'blog'])->middleware('permission:blog.view')->name('blog.index');
                Route::post('/blog', [Phase10AdminController::class, 'storePost'])->middleware('permission:blog.create')->name('blog.store');
                Route::put('/blog/{post}', [Phase10AdminController::class, 'updatePost'])->whereNumber('post')->middleware('permission:blog.update')->name('blog.update');
                Route::post('/blog/{post}/transition', [Phase10AdminController::class, 'transitionPost'])->whereNumber('post')->middleware('permission:blog.update')->name('blog.transition');
                Route::delete('/blog/{post}', [Phase10AdminController::class, 'destroyPost'])->whereNumber('post')->middleware('permission:blog.publish')->name('blog.destroy');
                Route::post('/blog/categories', [Phase10AdminController::class, 'storeBlogCategory'])->middleware('permission:blog.categories.manage')->name('blog.categories.store');
                Route::get('/banners', [Phase10AdminController::class, 'banners'])->middleware('permission:marketing.banners.manage')->name('banners.index');
                Route::post('/banners', [Phase10AdminController::class, 'storeBanner'])->middleware('permission:marketing.banners.manage')->name('banners.store');
                Route::put('/banners/{banner}', [Phase10AdminController::class, 'updateBanner'])->whereNumber('banner')->middleware('permission:marketing.banners.manage')->name('banners.update');
                Route::delete('/banners/{banner}', [Phase10AdminController::class, 'destroyBanner'])->whereNumber('banner')->middleware('permission:marketing.banners.manage')->name('banners.destroy');
                Route::get('/marketing/coupons', [Phase10AdminController::class, 'coupons'])->middleware('permission:marketing.coupons.manage')->name('marketing.coupons');
                Route::post('/marketing/coupons', [Phase10AdminController::class, 'storeCoupon'])->middleware('permission:marketing.coupons.manage')->name('marketing.coupons.store');
                Route::put('/marketing/coupons/{coupon}', [Phase10AdminController::class, 'updateCoupon'])->whereNumber('coupon')->middleware('permission:marketing.coupons.manage')->name('marketing.coupons.update');
                Route::delete('/marketing/coupons/{coupon}', [Phase10AdminController::class, 'destroyCoupon'])->whereNumber('coupon')->middleware('permission:marketing.coupons.manage')->name('marketing.coupons.destroy');
                Route::get('/marketing/referrals', [Phase10AdminController::class, 'referrals'])->middleware('permission:marketing.referrals.view')->name('marketing.referrals');
                Route::post('/marketing/referrals/{referral}/approve', [Phase10AdminController::class, 'approveReferral'])->whereNumber('referral')->middleware('permission:marketing.referrals.manage')->name('marketing.referrals.approve');
                Route::post('/marketing/referrals/{referral}/void', [Phase10AdminController::class, 'voidReferral'])->whereNumber('referral')->middleware('permission:marketing.referrals.manage')->name('marketing.referrals.void');
                Route::get('/marketing/memberships', [Phase10AdminController::class, 'memberships'])->middleware('permission:marketing.memberships.manage')->name('marketing.memberships');
                Route::post('/marketing/membership-plans', [Phase10AdminController::class, 'storePlan'])->middleware('permission:marketing.memberships.manage')->name('marketing.plans.store');
                Route::put('/marketing/membership-plans/{plan}', [Phase10AdminController::class, 'updatePlan'])->whereNumber('plan')->middleware('permission:marketing.memberships.manage')->name('marketing.plans.update');
                Route::delete('/marketing/membership-plans/{plan}', [Phase10AdminController::class, 'destroyPlan'])->whereNumber('plan')->middleware('permission:marketing.memberships.manage')->name('marketing.plans.destroy');
                Route::get('/support', [Phase10AdminController::class, 'supportIndex'])->middleware('permission:support.tickets.view')->name('support.index');
                Route::get('/support/{uuid}', [Phase10AdminController::class, 'supportShow'])->middleware('permission:support.tickets.view')->name('support.show');
                Route::post('/support/{uuid}/reply', [Phase10AdminController::class, 'supportReply'])->middleware('permission:support.tickets.manage')->name('support.reply');
                Route::put('/support/{uuid}', [Phase10AdminController::class, 'supportUpdate'])->middleware('permission:support.tickets.manage')->name('support.update');
                Route::post('/support-categories', [Phase10AdminController::class, 'storeSupportCategory'])->middleware('permission:support.categories.manage')->name('support.categories.store');
                Route::get('/analytics', [Phase10AdminController::class, 'analytics'])->middleware('permission:analytics.view')->name('analytics.index');
                Route::get('/notifications/deliveries', [Phase10AdminController::class, 'deliveries'])->middleware('permission:notifications.deliveries.view')->name('notifications.deliveries');
                Route::post('/notifications/deliveries/{delivery}/retry', [Phase10AdminController::class, 'retryDelivery'])->whereNumber('delivery')->middleware('permission:notifications.deliveries.view')->name('notifications.deliveries.retry');

                // Any-of permission check lives in the controller (ai/live/stories admin).
                Route::get('/reports/phase6', [Phase6ReportsController::class, 'index'])
                    ->name('reports.phase6');

                // Admin's own profile (shared profile backend, admin chrome)
                Route::prefix('profile')->name('profile.')->group(function () {
                    Route::get('/', [AdminProfileController::class, 'show'])
                        ->middleware('permission:profile.view')->name('show');
                    Route::put('/', [ProfileController::class, 'update'])
                        ->middleware('permission:profile.update')->name('update');
                    Route::post('/avatar', [ProfileController::class, 'updateAvatar'])
                        ->middleware('permission:profile.update')->name('avatar');
                    Route::put('/password', [ProfileController::class, 'updatePassword'])
                        ->middleware('permission:profile.update')->name('password');
                    Route::post('/addresses', [ProfileController::class, 'storeAddress'])
                        ->middleware('permission:profile.update')->name('addresses.store');
                    Route::put('/addresses/{address}', [ProfileController::class, 'updateAddress'])
                        ->middleware('permission:profile.update')->name('addresses.update');
                    Route::delete('/addresses/{address}', [ProfileController::class, 'destroyAddress'])
                        ->middleware('permission:profile.update')->name('addresses.destroy');
                    Route::put('/consents', [ProfileController::class, 'updateConsents'])
                        ->middleware('permission:profile.update')->name('consents.update');
                    Route::get('/devices', [AdminProfileController::class, 'devices'])
                        ->middleware('permission:profile.view')->name('devices');
                    Route::delete('/devices/{device}', [DeviceController::class, 'destroy'])
                        ->middleware('permission:profile.update')->name('devices.destroy');
                    Route::post('/devices/logout-others', [DeviceController::class, 'logoutOthers'])
                        ->middleware('permission:profile.update')->name('devices.logout-others');
                    Route::delete('/tokens/{token}', [DeviceController::class, 'destroyToken'])
                        ->middleware('permission:profile.update')->name('tokens.destroy');
                });
            });
    });
});
