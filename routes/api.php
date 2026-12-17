<?php

use App\Http\Controllers\Admin\Phase6ReportsController;
use App\Http\Controllers\Api\V1\AdminAstrologerController;
use App\Http\Controllers\Api\V1\AdminAuditLogController;
use App\Http\Controllers\Api\V1\AdminCountryController;
use App\Http\Controllers\Api\V1\AdminCurrencyController;
use App\Http\Controllers\Api\V1\AdminFeatureFlagController;
use App\Http\Controllers\Api\V1\AdminLocaleController;
use App\Http\Controllers\Api\V1\AdminNotificationTemplateController;
use App\Http\Controllers\Api\V1\AdminPermissionController;
use App\Http\Controllers\Api\V1\AdminRoleController;
use App\Http\Controllers\Api\V1\AdminSettingsController;
use App\Http\Controllers\Api\V1\AdminTranslationController;
use App\Http\Controllers\Api\V1\AdminUserController;
use App\Http\Controllers\Api\V1\AdminUserRoleController;
use App\Http\Controllers\Api\V1\Ai\AdminAiApiController;
use App\Http\Controllers\Api\V1\Ai\AiApiController;
use App\Http\Controllers\Api\V1\AstrologerApiController;
use App\Http\Controllers\Api\V1\Astrology\AdminAstrologyApiController;
use App\Http\Controllers\Api\V1\Astrology\AstrologyApiController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\Consultations\AdminConsultationApiController;
use App\Http\Controllers\Api\V1\Consultations\AgoraWebhookController;
use App\Http\Controllers\Api\V1\Consultations\ConsultationApiController;
use App\Http\Controllers\Api\V1\EmailVerificationController;
use App\Http\Controllers\Api\V1\Finance\AdminFinanceApiController;
use App\Http\Controllers\Api\V1\Finance\FinanceApiController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\Live\AdminGiftApiController;
use App\Http\Controllers\Api\V1\Live\AdminLiveApiController;
use App\Http\Controllers\Api\V1\Live\GiftApiController;
use App\Http\Controllers\Api\V1\Live\LiveApiController;
use App\Http\Controllers\Api\V1\Mobile\MobileController;
use App\Http\Controllers\Api\V1\Live\ReplayWebhookController;
use App\Http\Controllers\Api\V1\OtpController;
use App\Http\Controllers\Api\V1\PasswordController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\SecurityController;
use App\Http\Controllers\Api\V1\Puja\AdminPujaApiController;
use App\Http\Controllers\Api\V1\Puja\PujaApiController;
use App\Http\Controllers\Api\V1\Shop\AdminShopApiController;
use App\Http\Controllers\Api\V1\Courses\AdminCourseApiController;
use App\Http\Controllers\Api\V1\Courses\CourseApiController;
use App\Http\Controllers\Api\V1\Shop\ShopApiController;
use App\Http\Controllers\Api\V1\Stories\AdminStoryApiController;
use App\Http\Controllers\Api\V1\Stories\StoryApiController;
use App\Http\Controllers\Api\V1\Phase10\Phase10ApiController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| ASK ASTRO API v1 (Flutter-ready)
|--------------------------------------------------------------------------
| All responses use the envelope { success, data?, message? } on success and
| { success: false, error: { code, message, details? } } on failure.
*/

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::get('/health', HealthController::class)->name('health');

    // Phase 12 mobile bootstrap (public; optional token personalizes flags).
    Route::get('/app/config', [MobileController::class, 'appConfig'])->name('app.config');
    Route::get('/app/version', [MobileController::class, 'appConfig'])->name('app.version');

    // Public astrologer marketplace (approved + active + visible only).
    Route::get('/astrologers', [AstrologerApiController::class, 'index'])->name('astrologers.index');
    Route::get('/astrologers/{slug}', [AstrologerApiController::class, 'show'])->name('astrologers.show');
    Route::get('/astrologers/{slug}/slots', [AstrologerApiController::class, 'slots'])->name('astrologers.slots');
    Route::get('/specializations', [AstrologerApiController::class, 'specializations'])->name('specializations.index');

    // Phase 5 public astrology: calculated panchang/muhurat + editorial horoscope.
    Route::get('/panchang', [AstrologyApiController::class, 'panchang'])->name('panchang');
    Route::get('/muhurat', [AstrologyApiController::class, 'muhurat'])->name('muhurat');
    Route::get('/horoscope/{period}/{sign}', [AstrologyApiController::class, 'horoscope'])->name('horoscope.show');

    // Phase 6 live streaming (public room; chat/gifts auth-only below).
    Route::get('/live', [LiveApiController::class, 'index'])->name('live.index');
    Route::get('/gifts', [GiftApiController::class, 'catalog'])->name('gifts.catalog');
    Route::post('/webhooks/live-replay', ReplayWebhookController::class)->name('webhooks.live-replay');
    Route::post('/live/{live}/join', [LiveApiController::class, 'join'])->whereNumber('live')->middleware('throttle:120,1')->name('live.join');
    Route::post('/live/{live}/heartbeat', [LiveApiController::class, 'heartbeat'])->whereNumber('live')->middleware('throttle:120,1')->name('live.heartbeat');
    Route::post('/live/{live}/leave', [LiveApiController::class, 'leave'])->whereNumber('live')->name('live.leave');
    Route::post('/live/{live}/token', [LiveApiController::class, 'token'])->whereNumber('live')->middleware('throttle:60,1')->name('live.token');
    Route::get('/live/{live}/state', [LiveApiController::class, 'state'])->whereNumber('live')->name('live.state');
    Route::get('/live/{live}/messages', [LiveApiController::class, 'messages'])->whereNumber('live')->name('live.messages.index');
    Route::get('/live/{live}/replay', [LiveApiController::class, 'replay'])->whereNumber('live')->name('live.replay');
    Route::get('/astrologers/{astrologerProfileId}/live-badge', [LiveApiController::class, 'badge'])->whereNumber('astrologerProfileId')->name('astrologers.live-badge');
    Route::get('/live/{live}', [LiveApiController::class, 'show'])->whereNumber('live')->name('live.show');

    Route::get('/stories/rail', [StoryApiController::class, 'rail'])->name('stories.rail');
    Route::middleware('auth:sanctum')->get('/stories/mine', [StoryApiController::class, 'mine'])->name('stories.mine');
    Route::get('/stories/{story}', [StoryApiController::class, 'show'])->name('stories.show');
    Route::post('/stories/{story}/view', [StoryApiController::class, 'view'])
        ->middleware('throttle:120,1')->name('stories.view');

    // Phase 7 e-Puja public catalog.
    Route::get('/puja/categories', [PujaApiController::class, 'categories'])->name('puja.categories');
    Route::get('/puja/services', [PujaApiController::class, 'services'])->name('puja.services');
    Route::get('/puja/services/{slug}', [PujaApiController::class, 'service'])->name('puja.services.show');

// Phase 8 AstroShop public catalog + guest cart (X-Cart-Token header).
    Route::get('/shop/categories', [ShopApiController::class, 'categories'])->name('shop.categories');
    Route::get('/shop/provinces', [ShopApiController::class, 'provinces'])->name('shop.provinces');
    Route::get('/shop/products', [ShopApiController::class, 'products'])->name('shop.products');
    Route::get('/shop/products/{slug}', [ShopApiController::class, 'product'])->name('shop.products.show');
    Route::get('/shop/cart', [ShopApiController::class, 'cart'])->name('shop.cart');
    Route::post('/shop/cart/items', [ShopApiController::class, 'addCartItem'])->middleware('throttle:60,1')->name('shop.cart.items.store');
    Route::put('/shop/cart/items', [ShopApiController::class, 'updateCartItem'])->middleware('throttle:60,1')->name('shop.cart.items.update');
    Route::delete('/shop/cart/items/{variant}', [ShopApiController::class, 'removeCartItem'])->whereNumber('variant')->name('shop.cart.items.destroy');
    Route::post('/shop/cart/coupon', [ShopApiController::class, 'applyCoupon'])->middleware('throttle:20,1')->name('shop.cart.coupon');


    // Phase 9 Courses public catalog + certificate verification.
    Route::get('/courses/categories', [CourseApiController::class, 'categories'])->name('courses.categories');
    Route::get('/courses', [CourseApiController::class, 'courses'])->name('courses.index');
    Route::get('/courses/certificates/verify/{code}', [CourseApiController::class, 'verifyCertificate'])->name('courses.certificates.verify');
    Route::get('/courses/{slug}', [CourseApiController::class, 'course'])
        ->where('slug', '(?!my-learning$|instructor$|learn$|certificates$|lessons$|categories$)[a-z0-9-]+')->name('courses.show');


    // Phase 10 public CMS/blog/SEO/homepage/contact.
    Route::get('/cms/pages', [Phase10ApiController::class, 'pages'])->name('cms.pages');
    Route::get('/cms/pages/{slug}', [Phase10ApiController::class, 'page'])->name('cms.page');
    Route::get('/blog', [Phase10ApiController::class, 'blog'])->name('blog.index');
    Route::get('/blog/{slug}', [Phase10ApiController::class, 'blogPost'])->name('blog.show');
    Route::get('/homepage', [Phase10ApiController::class, 'homepage'])->name('homepage');
    Route::get('/seo', [Phase10ApiController::class, 'seo'])->name('seo');
    Route::get('/membership/plans', [Phase10ApiController::class, 'membershipPlans'])->name('membership.plans');
    Route::post('/contact', [Phase10ApiController::class, 'contact'])->middleware('throttle:10,1')->name('contact.store');

    Route::middleware('throttle:auth')->group(function () {
        Route::post('/auth/register', [AuthController::class, 'register'])->name('auth.register');
        Route::post('/auth/login', [AuthController::class, 'login'])->name('auth.login');
    });

    Route::middleware('throttle:password-reset')->group(function () {
        Route::post('/auth/forgot-password', [PasswordController::class, 'forgot'])
            ->name('auth.forgot-password');
        Route::post('/auth/reset-password', [PasswordController::class, 'reset'])
            ->name('auth.reset-password');
    });

    // OTP: 503 feature_unavailable until provider configured + flag on.
    Route::middleware('throttle:otp')->group(function () {
        Route::post('/auth/otp/request', [OtpController::class, 'request'])->name('auth.otp.request');
        Route::post('/auth/otp/verify', [OtpController::class, 'verify'])->name('auth.otp.verify');
    });

    // Signed email verification link (no token required).
    Route::get('/auth/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:verification'])
        ->name('auth.verification.verify');

    // Signed payment webhooks (signature verified in controller; duplicates no-op).
    Route::post('/payments/webhooks/{provider}', [FinanceApiController::class, 'webhook'])->name('payments.webhook');

    // Agora notification webhook (HMAC verified; 503 until secret set).
    Route::post('/webhooks/agora', AgoraWebhookController::class)->name('webhooks.agora');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::post('/auth/token/refresh', [MobileController::class, 'refreshToken'])
            ->middleware('throttle:30,1')->name('auth.token.refresh');
        Route::post('/auth/logout-all', [MobileController::class, 'logoutAll'])
            ->middleware('throttle:10,1')->name('auth.logout-all');
        Route::delete('/profile/account', [MobileController::class, 'deleteAccount'])
            ->middleware('throttle:5,1')->name('profile.account.delete');
        Route::post('/auth/email/verification-notification', [EmailVerificationController::class, 'resend'])
            ->middleware('throttle:verification')->name('auth.verification.resend');

        // Below: verified email required only when the flag is enabled.
        Route::middleware('email.verified')->group(function () {
            Route::get('/auth/devices', [AuthController::class, 'devices'])->name('auth.devices');
            Route::delete('/auth/devices/{device}', [AuthController::class, 'destroyDevice'])
                ->name('auth.devices.destroy');
            Route::delete('/auth/tokens/{token}', [AuthController::class, 'destroyToken'])
                ->name('auth.tokens.destroy');
            Route::post('/auth/logout-other-devices', [AuthController::class, 'logoutOtherDevices'])
                ->name('auth.logout-other-devices');

            // Phase 12 native mobile devices (push token registration).
            Route::get('/devices', [MobileController::class, 'listDevices'])->name('devices.index');
            Route::post('/devices', [MobileController::class, 'registerDevice'])
                ->middleware('throttle:30,1')->name('devices.store');
            Route::put('/devices/{deviceId}', [MobileController::class, 'updateDevice'])
                ->where('deviceId', '[A-Za-z0-9._-]{8,128}')->name('devices.update');
            Route::delete('/devices/{deviceId}', [MobileController::class, 'unregisterDevice'])
                ->where('deviceId', '[A-Za-z0-9._-]{8,128}')->name('devices.destroy');


            // Phase 10 account.
            Route::get('/membership', [Phase10ApiController::class, 'myMembership'])->name('membership.mine');
            Route::post('/membership/purchase', [Phase10ApiController::class, 'purchaseMembership'])->middleware('throttle:30,1')->name('membership.purchase');
            Route::post('/membership/{uuid}/cancel', [Phase10ApiController::class, 'cancelMembership'])->name('membership.cancel');
            Route::post('/coupons/quote', [Phase10ApiController::class, 'couponQuote'])->middleware('throttle:20,1')->name('coupons.quote');
            Route::get('/referrals/mine', [Phase10ApiController::class, 'myReferral'])->name('referrals.mine');
            Route::get('/support/tickets', [Phase10ApiController::class, 'supportTickets'])->name('support.tickets');
            Route::post('/support/tickets', [Phase10ApiController::class, 'supportStore'])->middleware('throttle:20,1')->name('support.store');
            Route::get('/support/tickets/{uuid}', [Phase10ApiController::class, 'supportShow'])->name('support.show');
            Route::post('/support/tickets/{uuid}/reply', [Phase10ApiController::class, 'supportReply'])->name('support.reply');
            Route::post('/support/tickets/{uuid}/rate', [Phase10ApiController::class, 'supportRate'])->name('support.rate');
            Route::get('/notifications/preferences', [Phase10ApiController::class, 'notificationPrefs'])->name('notifications.preferences');
            Route::put('/notifications/preferences', [Phase10ApiController::class, 'updateNotificationPrefs'])->name('notifications.preferences.update');
            Route::post('/notifications/push-subscribe', [Phase10ApiController::class, 'pushSubscribe'])->middleware('throttle:30,1')->name('notifications.push');
            Route::post('/notifications/push-unsubscribe', [Phase10ApiController::class, 'pushUnsubscribe'])->middleware('throttle:30,1')->name('notifications.push.unsubscribe');

            // Phase 11 MFA management.
            Route::get('/profile/security', [SecurityController::class, 'status'])->name('profile.security');
            Route::post('/profile/security/mfa/enroll', [SecurityController::class, 'enroll'])->middleware('throttle:two-factor')->name('profile.security.mfa.enroll');
            Route::post('/profile/security/mfa/confirm', [SecurityController::class, 'confirm'])->middleware('throttle:two-factor')->name('profile.security.mfa.confirm');
            Route::post('/profile/security/mfa/disable', [SecurityController::class, 'disable'])->middleware('throttle:two-factor')->name('profile.security.mfa.disable');
            Route::post('/profile/security/mfa/recovery-codes', [SecurityController::class, 'regenerateRecoveryCodes'])->middleware('throttle:two-factor')->name('profile.security.mfa.recovery');

            Route::prefix('profile')->name('profile.')->group(function () {
                Route::get('/', [ProfileController::class, 'show'])->name('show');
                Route::put('/', [ProfileController::class, 'update'])->name('update');
                Route::post('/avatar', [ProfileController::class, 'updateAvatar'])->name('avatar');
                Route::put('/password', [ProfileController::class, 'updatePassword'])->name('password');
                Route::get('/addresses', [ProfileController::class, 'addresses'])->name('addresses.index');
                Route::post('/addresses', [ProfileController::class, 'storeAddress'])->name('addresses.store');
                Route::put('/addresses/{address}', [ProfileController::class, 'updateAddress'])->name('addresses.update');
                Route::delete('/addresses/{address}', [ProfileController::class, 'destroyAddress'])->name('addresses.destroy');
                Route::get('/consents', [ProfileController::class, 'consents'])->name('consents.index');
                Route::put('/consents', [ProfileController::class, 'updateConsents'])->name('consents.update');
            });

            // Marketplace: favorites, own application, presence, reservations.
            Route::post('/astrologers/{slug}/favorite', [AstrologerApiController::class, 'toggleFavorite'])->name('astrologers.favorite');
            Route::get('/favorites', [AstrologerApiController::class, 'favorites'])->name('favorites');
            Route::post('/astrologers/{slug}/reservations', [AstrologerApiController::class, 'reserve'])->name('astrologers.reserve');
            Route::get('/reservations', [AstrologerApiController::class, 'myReservations'])->name('reservations.index');
            Route::post('/reservations/{reservation}/cancel', [AstrologerApiController::class, 'cancelReservation'])->name('reservations.cancel');
            Route::get('/astrologer/application', [AstrologerApiController::class, 'myApplication'])->name('astrologer.application');
            Route::put('/astrologer/application', [AstrologerApiController::class, 'updateMyApplication'])->name('astrologer.application.update');
            Route::post('/astrologer/application/submit', [AstrologerApiController::class, 'submitMyApplication'])->name('astrologer.application.submit');
            Route::post('/astrologer/application/documents', [AstrologerApiController::class, 'storeDocument'])->name('astrologer.documents.store');
            Route::get('/astrologer/application/documents/{document}/download', [AstrologerApiController::class, 'downloadDocument'])->name('astrologer.documents.download');
            Route::post('/astrologer/online-status', [AstrologerApiController::class, 'setOnlineStatus'])->name('astrologer.online-status');
            Route::put('/astrologer/availability', [AstrologerApiController::class, 'updateAvailability'])->name('astrologer.availability.update');
            Route::get('/notifications', [AstrologerApiController::class, 'notifications'])->name('notifications.index');
            Route::post('/notifications/read', [AstrologerApiController::class, 'markNotificationsRead'])->name('notifications.read');

            // Wallet / payments / earnings (Phase 3)
            Route::get('/wallet', [FinanceApiController::class, 'wallet'])->name('wallet.show');
            Route::get('/wallet/transactions', [FinanceApiController::class, 'transactions'])->name('wallet.transactions');
            Route::post('/wallet/recharge', [FinanceApiController::class, 'recharge'])->middleware('throttle:60,1')->name('wallet.recharge');
            Route::get('/wallet/payments/{uuid}', [FinanceApiController::class, 'payment'])->name('wallet.payments.show');
            Route::post('/wallet/payments/{uuid}/manual-proof', [FinanceApiController::class, 'manualProof'])->name('wallet.manual-proof');
            Route::post('/wallet/coins/redeem', [FinanceApiController::class, 'redeemCoins'])->name('wallet.coins.redeem');
            Route::get('/astrologer/earnings', [FinanceApiController::class, 'earnings'])->name('astrologer.earnings');
            Route::post('/astrologer/earnings/payout-methods', [FinanceApiController::class, 'storePayoutMethod'])->name('astrologer.payout-methods.store');
            Route::post('/astrologer/earnings/withdraw', [FinanceApiController::class, 'withdraw'])->name('astrologer.withdraw');

            // Consultations (Phase 4): parity with the web workspace.
            Route::prefix('consultations')->name('consultations.')->group(function () {
                Route::get('/', [ConsultationApiController::class, 'index'])->name('index');
                Route::post('/', [ConsultationApiController::class, 'store'])->middleware('throttle:30,1')->name('store');
                Route::get('/{uuid}', [ConsultationApiController::class, 'show'])->name('show');
                Route::get('/{uuid}/state', [ConsultationApiController::class, 'state'])->name('state');
                Route::post('/{uuid}/accept', [ConsultationApiController::class, 'accept'])->name('accept');
                Route::post('/{uuid}/reject', [ConsultationApiController::class, 'reject'])->name('reject');
                Route::post('/{uuid}/cancel', [ConsultationApiController::class, 'cancel'])->name('cancel');
                Route::post('/{uuid}/connect', [ConsultationApiController::class, 'connect'])->name('connect');
                Route::post('/{uuid}/activate', [ConsultationApiController::class, 'activate'])->name('activate');
                Route::post('/{uuid}/end', [ConsultationApiController::class, 'end'])->name('end');
                Route::post('/{uuid}/heartbeat', [ConsultationApiController::class, 'heartbeat'])->middleware('throttle:120,1')->name('heartbeat');
                Route::post('/{uuid}/review', [ConsultationApiController::class, 'review'])->name('review');
                Route::post('/{uuid}/dispute', [ConsultationApiController::class, 'dispute'])->name('dispute');
                Route::get('/{uuid}/messages', [ConsultationApiController::class, 'messages'])->name('messages.index');
                Route::post('/{uuid}/messages', [ConsultationApiController::class, 'storeMessage'])->middleware('throttle:120,1')->name('messages.store');
                Route::post('/{uuid}/messages/read', [ConsultationApiController::class, 'markRead'])->name('messages.read');
                Route::post('/{uuid}/messages/delivered', [ConsultationApiController::class, 'markDelivered'])->name('messages.delivered');
                Route::post('/{uuid}/attachments', [ConsultationApiController::class, 'storeAttachment'])->middleware('throttle:60,1')->name('attachments.store');
                Route::get('/{uuid}/attachments/{attachment}/download', [ConsultationApiController::class, 'downloadAttachment'])->name('attachments.download');
                Route::post('/{uuid}/rtc-token', [ConsultationApiController::class, 'rtcToken'])->middleware('throttle:60,1')->name('rtc-token');
                Route::post('/{uuid}/call-events', [ConsultationApiController::class, 'callEvent'])->middleware('throttle:120,1')->name('call-events.store');
            });
            Route::get('/astrologer/consultations', [ConsultationApiController::class, 'astrologerIndex'])
                ->name('astrologer.consultations.index');

            // Vedic astrology (Phase 5): birth profiles, kundli, matchmaking.
            Route::middleware('permission:astrology.use')->group(function () {
                Route::get('/birth-profiles', [AstrologyApiController::class, 'birthProfiles'])->name('birth-profiles.index');
                Route::post('/birth-profiles', [AstrologyApiController::class, 'storeBirthProfile'])->name('birth-profiles.store');
                Route::put('/birth-profiles/{birthProfile}', [AstrologyApiController::class, 'updateBirthProfile'])->name('birth-profiles.update');
                Route::delete('/birth-profiles/{birthProfile}', [AstrologyApiController::class, 'destroyBirthProfile'])->name('birth-profiles.destroy');
                Route::post('/kundli', [AstrologyApiController::class, 'storeKundli'])->middleware('throttle:30,1')->name('kundli.store');
                Route::get('/kundli/{uuid}', [AstrologyApiController::class, 'showKundli'])->name('kundli.show');
                Route::get('/kundli/{uuid}/pdf', [AstrologyApiController::class, 'kundliPdf'])->name('kundli.pdf');
                Route::post('/matchmaking', [AstrologyApiController::class, 'storeMatchmaking'])->middleware('throttle:30,1')->name('matchmaking.store');
                Route::get('/matchmaking/{uuid}', [AstrologyApiController::class, 'showMatchmaking'])->name('matchmaking.show');
                Route::get('/matchmaking/{uuid}/pdf', [AstrologyApiController::class, 'matchmakingPdf'])->name('matchmaking.pdf');
            });

            // AI Astro (Phase 6): conversations, chat, usage, plans.
            Route::middleware('permission:ai.use')->prefix('ai')->name('ai.')->group(function () {
                Route::get('/conversations', [AiApiController::class, 'conversations'])->name('conversations.index');
                Route::post('/conversations', [AiApiController::class, 'storeConversation'])->middleware('throttle:30,1')->name('conversations.store');
                Route::get('/conversations/{uuid}', [AiApiController::class, 'showConversation'])->name('conversations.show');
                Route::delete('/conversations/{uuid}', [AiApiController::class, 'destroyConversation'])->name('conversations.destroy');
                Route::post('/conversations/{uuid}/messages', [AiApiController::class, 'send'])->middleware('throttle:30,1')->name('messages.store');
                Route::post('/conversations/{uuid}/stream', [AiApiController::class, 'stream'])->middleware('throttle:30,1')->name('messages.stream');
                Route::post('/messages/{message}/feedback', [AiApiController::class, 'feedback'])->name('messages.feedback');
                Route::get('/usage', [AiApiController::class, 'usage'])->name('usage');
                Route::get('/plans', [AiApiController::class, 'plans'])->name('plans');
                Route::get('/subscription', [AiApiController::class, 'subscription'])->name('subscription');
                Route::post('/subscribe', [AiApiController::class, 'subscribe'])->middleware('throttle:10,1')->name('subscribe');
            });

            // Phase 6 live hosting, chat, gifts.
            Route::post('/live', [LiveApiController::class, 'store'])->middleware('permission:live.host')->name('live.store');
            Route::get('/live/my', [LiveApiController::class, 'mySessions'])->middleware('permission:live.host')->name('live.my');
            Route::put('/live/{live}', [LiveApiController::class, 'update'])->whereNumber('live')->name('live.update');
            Route::post('/live/{live}/go-live', [LiveApiController::class, 'goLive'])->whereNumber('live')->name('live.go-live');
            Route::post('/live/{live}/end', [LiveApiController::class, 'end'])->whereNumber('live')->name('live.end');
            Route::post('/live/{live}/cancel', [LiveApiController::class, 'cancel'])->whereNumber('live')->name('live.cancel');
            Route::post('/live/{live}/slow-mode', [LiveApiController::class, 'slowMode'])->whereNumber('live')->name('live.slow-mode');
            Route::post('/live/{live}/replay', [LiveApiController::class, 'attachReplay'])->whereNumber('live')->name('live.replay.attach');
            Route::post('/live/{live}/messages', [LiveApiController::class, 'storeMessage'])->whereNumber('live')->middleware('throttle:120,1')->name('live.messages.store');
            Route::delete('/live/{live}/messages/{message}', [LiveApiController::class, 'deleteMessage'])->whereNumber(['live', 'message'])->name('live.messages.destroy');
            Route::post('/live/{live}/restrict', [LiveApiController::class, 'restrict'])->whereNumber('live')->name('live.restrict');
            Route::post('/live/{live}/unrestrict', [LiveApiController::class, 'unrestrict'])->whereNumber('live')->name('live.unrestrict');
            Route::post('/live/{live}/gifts', [LiveApiController::class, 'sendGift'])->whereNumber('live')->middleware('throttle:60,1')->name('live.gifts.send');
            Route::post('/astrologers/{slug}/gifts', [GiftApiController::class, 'sendToProfile'])->middleware('throttle:60,1')->name('astrologers.gifts.send');
            Route::get('/gifts/history/sent', [GiftApiController::class, 'sentHistory'])->name('gifts.history.sent');
            Route::get('/gifts/history/received', [GiftApiController::class, 'receivedHistory'])->name('gifts.history.received');

            Route::post('/stories/{story}/react', [StoryApiController::class, 'react'])
                ->middleware('throttle:60,1')->name('stories.react');
            Route::post('/stories', [StoryApiController::class, 'store'])
                ->middleware(['permission:stories.create', 'throttle:30,1'])->name('stories.store');
            Route::delete('/stories/{story}', [StoryApiController::class, 'destroy'])
                ->middleware('permission:stories.create')->name('stories.destroy');

            // Phase 7 e-Puja bookings + provider area.
            Route::middleware('permission:puja.book')->prefix('puja/bookings')->name('puja.bookings.')->group(function () {
                Route::get('/', [PujaApiController::class, 'myBookings'])->name('index');
                Route::post('/', [PujaApiController::class, 'storeBooking'])->middleware('throttle:30,1')->name('store');
                Route::get('/{uuid}', [PujaApiController::class, 'showBooking'])->name('show');
                Route::post('/{uuid}/pay', [PujaApiController::class, 'payBooking'])->middleware('throttle:30,1')->name('pay');
                Route::post('/{uuid}/cancel', [PujaApiController::class, 'cancelBooking'])->name('cancel');
                Route::post('/{uuid}/confirm', [PujaApiController::class, 'confirmBooking'])->name('confirm');
                Route::post('/{uuid}/dispute', [PujaApiController::class, 'disputeBooking'])->name('dispute');
            });
            Route::prefix('puja/provider')->name('puja.provider.')->group(function () {
                Route::get('/application', [PujaApiController::class, 'application'])->name('application');
                Route::put('/application', [PujaApiController::class, 'updateApplication'])->name('application.update');
                Route::post('/application/submit', [PujaApiController::class, 'submitApplication'])->name('application.submit');
                Route::post('/application/documents', [PujaApiController::class, 'storeDocument'])->name('documents.store');
                Route::delete('/application/documents/{document}', [PujaApiController::class, 'destroyDocument'])->whereNumber('document')->name('documents.destroy');
                Route::get('/dashboard', [PujaApiController::class, 'providerDashboard'])->middleware('permission:puja.provider.operate')->name('dashboard');
                Route::put('/availability', [PujaApiController::class, 'updateAvailability'])->middleware('permission:puja.provider.operate')->name('availability.update');
                Route::post('/bookings/{uuid}/accept', [PujaApiController::class, 'acceptBooking'])->middleware('permission:puja.provider.operate')->name('bookings.accept');
                Route::post('/bookings/{uuid}/decline', [PujaApiController::class, 'declineBooking'])->middleware('permission:puja.provider.operate')->name('bookings.decline');
                Route::post('/bookings/{uuid}/start', [PujaApiController::class, 'startBooking'])->middleware('permission:puja.provider.operate')->name('bookings.start');
                Route::post('/bookings/{uuid}/evidence', [PujaApiController::class, 'storeEvidence'])->middleware('permission:puja.provider.operate')->name('bookings.evidence');
                Route::post('/bookings/{uuid}/complete', [PujaApiController::class, 'completeBooking'])->middleware('permission:puja.provider.operate')->name('bookings.complete');
            });

// Phase 8 AstroShop checkout/orders/wishlist + vendor area.
            Route::middleware('permission:shop.buy')->group(function () {
                Route::post('/shop/checkout', [ShopApiController::class, 'checkout'])->middleware('throttle:30,1')->name('shop.checkout');
                Route::post('/shop/cart/merge', [ShopApiController::class, 'mergeCart'])->name('shop.cart.merge');
                Route::get('/shop/wishlist', [ShopApiController::class, 'wishlist'])->name('shop.wishlist');
                Route::post('/shop/wishlist/{product}', [ShopApiController::class, 'toggleWishlist'])->whereNumber('product')->name('shop.wishlist.toggle');
                Route::prefix('shop/orders')->name('shop.orders.')->group(function () {
                    Route::get('/', [ShopApiController::class, 'orders'])->name('index');
                    Route::get('/{uuid}', [ShopApiController::class, 'order'])->name('show');
                    Route::post('/{uuid}/pay', [ShopApiController::class, 'payOrder'])->middleware('throttle:30,1')->name('pay');
                    Route::post('/{uuid}/cancel', [ShopApiController::class, 'cancelOrder'])->name('cancel');
                    Route::post('/{uuid}/return', [ShopApiController::class, 'requestReturn'])->name('return');
                });
            });
            Route::prefix('shop/vendor')->name('shop.vendor.')->group(function () {
                Route::get('/application', [ShopApiController::class, 'vendorApplication'])->name('application');
                Route::put('/application', [ShopApiController::class, 'updateVendorApplication'])->name('application.update');
                Route::post('/application/submit', [ShopApiController::class, 'submitVendorApplication'])->name('application.submit');
                Route::post('/application/documents', [ShopApiController::class, 'storeVendorDocument'])->name('documents.store');
                Route::delete('/application/documents/{document}', [ShopApiController::class, 'destroyVendorDocument'])->whereNumber('document')->name('documents.destroy');
                Route::get('/application/documents/{document}/download', [ShopApiController::class, 'downloadVendorDocument'])->whereNumber('document')->name('documents.download');
                Route::middleware('permission:shop.vendor.operate')->group(function () {
                    Route::get('/dashboard', [ShopApiController::class, 'vendorDashboard'])->name('dashboard');
                    Route::post('/products', [ShopApiController::class, 'storeProduct'])->name('products.store');
                    Route::put('/products/{product}', [ShopApiController::class, 'updateProduct'])->whereNumber('product')->name('products.update');
                    Route::post('/products/{product}/transition', [ShopApiController::class, 'transitionProduct'])->whereNumber('product')->name('products.transition');
                    Route::post('/products/{product}/images', [ShopApiController::class, 'storeProductImage'])->whereNumber('product')->name('products.images.store');
                    Route::delete('/products/{product}/images/{image}', [ShopApiController::class, 'destroyProductImage'])->whereNumber(['product', 'image'])->name('products.images.destroy');
                    Route::put('/variants/{variant}/inventory', [ShopApiController::class, 'adjustInventory'])->whereNumber('variant')->name('variants.inventory');
                    Route::post('/sub-orders/{uuid}/transition', [ShopApiController::class, 'transitionSubOrder'])->name('sub-orders.transition');
                    Route::post('/sub-orders/{uuid}/collect-cod', [ShopApiController::class, 'collectCod'])->name('sub-orders.collect-cod');
                    Route::post('/payout-methods', [ShopApiController::class, 'storePayoutMethod'])->name('payout-methods.store');
                    Route::post('/withdraw', [ShopApiController::class, 'withdraw'])->name('withdraw');
                });
            });


            // Phase 9 Courses student + instructor.
            Route::middleware('permission:courses.learn')->group(function () {
                Route::post('/courses/{slug}/enroll', [CourseApiController::class, 'enroll'])->middleware('throttle:30,1')->name('courses.enroll');
                Route::get('/courses/my-learning', [CourseApiController::class, 'myLearning'])->name('courses.my-learning');
                Route::get('/courses/learn/{slug}', [CourseApiController::class, 'learn'])->name('courses.learn');
                Route::get('/courses/lessons/{lesson}', [CourseApiController::class, 'lesson'])->whereNumber('lesson')->name('courses.lessons.show');
                Route::post('/courses/lessons/{lesson}/progress', [CourseApiController::class, 'progress'])->whereNumber('lesson')->middleware('throttle:120,1')->name('courses.lessons.progress');
                Route::post('/courses/lessons/{lesson}/quiz-attempt', [CourseApiController::class, 'attemptQuiz'])->whereNumber('lesson')->middleware('throttle:30,1')->name('courses.lessons.quiz-attempt');
                Route::post('/courses/lessons/{lesson}/assignment', [CourseApiController::class, 'submitAssignment'])->whereNumber('lesson')->middleware('throttle:30,1')->name('courses.lessons.assignment');
                Route::post('/courses/{slug}/review', [CourseApiController::class, 'review'])->name('courses.review');
                Route::post('/courses/enrollments/{uuid}/refund', [CourseApiController::class, 'refund'])->name('courses.enrollments.refund');
                Route::get('/courses/certificates/{uuid}/pdf', [CourseApiController::class, 'certificatePdf'])->name('courses.certificates.pdf');
            });
            Route::prefix('courses/instructor')->name('courses.instructor.')->group(function () {
                Route::get('/application', [CourseApiController::class, 'instructorApplication'])->name('application');
                Route::put('/application', [CourseApiController::class, 'updateInstructorApplication'])->name('application.update');
                Route::post('/application/submit', [CourseApiController::class, 'submitInstructorApplication'])->name('application.submit');
                Route::post('/application/documents', [CourseApiController::class, 'storeInstructorDocument'])->name('documents.store');
                Route::delete('/application/documents/{document}', [CourseApiController::class, 'destroyInstructorDocument'])->whereNumber('document')->name('documents.destroy');
                Route::get('/application/documents/{document}/download', [CourseApiController::class, 'downloadInstructorDocument'])->whereNumber('document')->name('documents.download');
                Route::middleware('permission:courses.instructor.operate')->group(function () {
                    Route::get('/dashboard', [CourseApiController::class, 'instructorDashboard'])->name('dashboard');
                    Route::post('/courses', [CourseApiController::class, 'storeCourse'])->name('courses.store');
                    Route::put('/courses/{course}', [CourseApiController::class, 'updateCourse'])->whereNumber('course')->name('courses.update');
                    Route::post('/courses/{course}/thumbnail', [CourseApiController::class, 'uploadThumbnail'])->whereNumber('course')->name('courses.thumbnail');
                    Route::post('/courses/{course}/trailer', [CourseApiController::class, 'uploadTrailer'])->whereNumber('course')->name('courses.trailer');
                    Route::post('/courses/{course}/transition', [CourseApiController::class, 'transitionCourse'])->whereNumber('course')->name('courses.transition');
                    Route::post('/courses/{course}/sections', [CourseApiController::class, 'storeSection'])->whereNumber('course')->name('sections.store');
                    Route::put('/sections/{section}', [CourseApiController::class, 'updateSection'])->whereNumber('section')->name('sections.update');
                    Route::delete('/sections/{section}', [CourseApiController::class, 'destroySection'])->whereNumber('section')->name('sections.destroy');
                    Route::post('/courses/{course}/lessons', [CourseApiController::class, 'storeLesson'])->whereNumber('course')->name('lessons.store');
                    Route::put('/lessons/{lesson}', [CourseApiController::class, 'updateLesson'])->whereNumber('lesson')->name('lessons.update');
                    Route::delete('/lessons/{lesson}', [CourseApiController::class, 'destroyLesson'])->whereNumber('lesson')->name('lessons.destroy');
                    Route::post('/submissions/{uuid}/grade', [CourseApiController::class, 'gradeSubmission'])->name('submissions.grade');
                    Route::post('/payout-methods', [CourseApiController::class, 'storePayoutMethod'])->name('payout-methods.store');
                    Route::post('/withdraw', [CourseApiController::class, 'withdraw'])->name('withdraw');
                });
            });

            Route::get('/admin/reports/phase6', [Phase6ReportsController::class, 'index'])->middleware(['permission:dashboard.admin.view', 'mfa.enrolled'])->name('admin.reports.phase6'); // final audit: match web gate (controller also checks module permission)

            // Permission-based admin area (staff with dashboard.admin.view
            // may enter; each route keeps its granular permission).
            Route::middleware(['permission:dashboard.admin.view', 'mfa.enrolled'])
                ->prefix('admin')->name('admin.')->group(function () {
                    Route::get('/settings', [AdminSettingsController::class, 'index'])
                        ->middleware('permission:settings.view')->name('settings.index');
                    Route::put('/settings', [AdminSettingsController::class, 'update'])
                        ->middleware('permission:settings.update')->name('settings.update');
                    Route::post('/settings', [AdminSettingsController::class, 'update'])
                        ->middleware('permission:settings.update')->name('settings.update.post');
                    Route::prefix('finance')->name('finance.')->group(function () {
                        Route::get('/', [AdminFinanceApiController::class, 'dashboard'])->middleware('permission:finance.view')->name('index');
                        Route::get('/transactions', [AdminFinanceApiController::class, 'transactions'])->middleware('permission:finance.view')->name('transactions');
                        Route::get('/payments', [AdminFinanceApiController::class, 'payments'])->middleware('permission:finance.view')->name('payments');
                        Route::post('/payments/{uuid}/refund', [AdminFinanceApiController::class, 'refund'])->middleware('permission:finance.refund')->name('payments.refund');
                        Route::post('/payments/{uuid}/verify-manual', [AdminFinanceApiController::class, 'verifyManual'])->middleware('permission:finance.payments.verify')->name('payments.verify-manual');
                        Route::get('/withdrawals', [AdminFinanceApiController::class, 'withdrawals'])->middleware('permission:finance.view')->name('withdrawals');
                        Route::post('/withdrawals/{uuid}/approve', [AdminFinanceApiController::class, 'approveWithdrawal'])->middleware('permission:finance.withdrawals.review')->name('withdrawals.approve');
                        Route::post('/withdrawals/{uuid}/reject', [AdminFinanceApiController::class, 'rejectWithdrawal'])->middleware('permission:finance.withdrawals.review')->name('withdrawals.reject');
                        Route::post('/withdrawals/{uuid}/mark-paid', [AdminFinanceApiController::class, 'markPaid'])->middleware('permission:finance.payouts.record')->name('withdrawals.mark-paid');
                        Route::post('/adjust', [AdminFinanceApiController::class, 'adjust'])->middleware('permission:finance.adjust')->name('adjust');
                        Route::get('/commission-rules', [AdminFinanceApiController::class, 'commissionRules'])->middleware('permission:finance.view')->name('commission-rules.index');
                        Route::post('/commission-rules', [AdminFinanceApiController::class, 'storeCommissionRule'])->middleware('permission:finance.commission.manage')->name('commission-rules.store');
                        Route::get('/packages', [AdminFinanceApiController::class, 'packages'])->middleware('permission:finance.view')->name('packages.index');
                        Route::post('/packages', [AdminFinanceApiController::class, 'storePackage'])->middleware('permission:finance.packages.manage')->name('packages.store');
                        Route::get('/rates', [AdminFinanceApiController::class, 'rates'])->middleware('permission:finance.view')->name('rates.index');
                        Route::post('/rates', [AdminFinanceApiController::class, 'storeRate'])->middleware('permission:finance.rates.manage')->name('rates.store');
                    });

                    Route::put('/users/{user}/roles', [AdminUserRoleController::class, 'update'])
                        ->middleware('permission:roles.update')->name('users.roles.update');

                    // Astrologer verification + marketplace admin
                    Route::get('/astrologers', [AdminAstrologerController::class, 'index'])
                        ->middleware('permission:astrologers.view')->name('astrologers.index');
                    Route::get('/astrologers/{astrologer}', [AdminAstrologerController::class, 'show'])
                        ->middleware('permission:astrologers.view')->name('astrologers.show');
                    Route::get('/astrologer-documents/{document}', [AdminAstrologerController::class, 'document'])
                        ->middleware('permission:astrologers.view')->name('astrologer-documents.show');
                    Route::post('/astrologers/{astrologer}/approve', [AdminAstrologerController::class, 'approve'])
                        ->middleware('permission:astrologers.approve')->name('astrologers.approve');
                    Route::post('/astrologers/{astrologer}/reject', [AdminAstrologerController::class, 'reject'])
                        ->middleware('permission:astrologers.reject')->name('astrologers.reject');
                    Route::post('/astrologers/{astrologer}/request-corrections', [AdminAstrologerController::class, 'requestCorrections'])
                        ->middleware('permission:astrologers.request-corrections')->name('astrologers.request-corrections');
                    Route::post('/astrologers/{astrologer}/suspend', [AdminAstrologerController::class, 'suspend'])
                        ->middleware('permission:astrologers.suspend')->name('astrologers.suspend');
                    Route::post('/astrologers/{astrologer}/reactivate', [AdminAstrologerController::class, 'reactivate'])
                        ->middleware('permission:astrologers.reactivate')->name('astrologers.reactivate');
                    Route::get('/specializations', [AdminAstrologerController::class, 'specializations'])
                        ->middleware('permission:specializations.manage')->name('specializations.index');
                    Route::post('/specializations', [AdminAstrologerController::class, 'storeSpecialization'])
                        ->middleware('permission:specializations.manage')->name('specializations.store');
                    Route::put('/specializations/{specialization}', [AdminAstrologerController::class, 'updateSpecialization'])
                        ->middleware('permission:specializations.manage')->name('specializations.update');
                    Route::delete('/specializations/{specialization}', [AdminAstrologerController::class, 'destroySpecialization'])
                        ->middleware('permission:specializations.manage')->name('specializations.destroy');
                    Route::get('/pricing-rules', [AdminAstrologerController::class, 'pricingRules'])
                        ->middleware('permission:pricing.manage')->name('pricing-rules.index');
                    Route::post('/pricing-rules', [AdminAstrologerController::class, 'storePricingRule'])
                        ->middleware('permission:pricing.manage')->name('pricing-rules.store');
                    Route::put('/pricing-rules/{pricingRule}', [AdminAstrologerController::class, 'updatePricingRule'])
                        ->middleware('permission:pricing.manage')->name('pricing-rules.update');
                    Route::delete('/pricing-rules/{pricingRule}', [AdminAstrologerController::class, 'destroyPricingRule'])
                        ->middleware('permission:pricing.manage')->name('pricing-rules.destroy');

                    // Admin users / roles / feature flags / audit logs
                    Route::get('/users', [AdminUserController::class, 'index'])
                        ->middleware('permission:users.view')->name('users.index');
                    Route::post('/users', [AdminUserController::class, 'store'])
                        ->middleware('permission:users.create')->name('users.store');
                    Route::get('/users/{user}', [AdminUserController::class, 'show'])
                        ->middleware('permission:users.view')->name('users.show');
                    Route::put('/users/{user}', [AdminUserController::class, 'update'])
                        ->middleware('permission:users.update')->name('users.update');
                    Route::delete('/users/{user}', [AdminUserController::class, 'destroy'])
                        ->middleware('permission:users.delete')->name('users.destroy');

                    Route::get('/roles', [AdminRoleController::class, 'index'])
                        ->middleware('permission:roles.view')->name('roles.index');
                    Route::post('/roles', [AdminRoleController::class, 'store'])
                        ->middleware('permission:roles.create')->name('roles.store');
                    Route::get('/roles/{role}', [AdminRoleController::class, 'show'])
                        ->middleware('permission:roles.view')->name('roles.show');
                    Route::put('/roles/{role}', [AdminRoleController::class, 'update'])
                        ->middleware('permission:roles.update')->name('roles.update');
                    Route::delete('/roles/{role}', [AdminRoleController::class, 'destroy'])
                        ->middleware('permission:roles.delete')->name('roles.destroy');

                    Route::get('/feature-flags', [AdminFeatureFlagController::class, 'index'])
                        ->middleware('permission:feature-flags.view')->name('feature-flags.index');
                    Route::post('/feature-flags', [AdminFeatureFlagController::class, 'store'])
                        ->middleware('permission:feature-flags.create')->name('feature-flags.store');
                    Route::put('/feature-flags/{featureFlag}', [AdminFeatureFlagController::class, 'update'])
                        ->middleware('permission:feature-flags.update')->name('feature-flags.update');
                    Route::post('/feature-flags/{featureFlag}/toggle', [AdminFeatureFlagController::class, 'toggle'])
                        ->middleware('permission:feature-flags.update')->name('feature-flags.toggle');
                    Route::delete('/feature-flags/{featureFlag}', [AdminFeatureFlagController::class, 'destroy'])
                        ->middleware('permission:feature-flags.delete')->name('feature-flags.destroy');

                    Route::get('/audit-logs', [AdminAuditLogController::class, 'index'])
                        ->middleware('permission:audit-logs.view')->name('audit-logs.index');
                    Route::get('/audit-logs/{auditLog}', [AdminAuditLogController::class, 'show'])
                        ->middleware('permission:audit-logs.view')->name('audit-logs.show');
                    // Permissions (metadata only; slug immutable) + reference
                    // data + notification templates — API parity with web panel.
                    Route::get('/permissions', [AdminPermissionController::class, 'index'])
                        ->middleware('permission:permissions.view')->name('permissions.index');
                    Route::put('/permissions/{permission}', [AdminPermissionController::class, 'update'])
                        ->middleware('permission:permissions.update')->name('permissions.update');

                    foreach ([
                        ['countries', AdminCountryController::class, 'country'],
                        ['currencies', AdminCurrencyController::class, 'currency'],
                        ['locales', AdminLocaleController::class, 'locale'],
                    ] as [$resource, $controller, $param]) {
                        Route::get("/{$resource}", [$controller, 'index'])
                            ->middleware("permission:{$resource}.view")->name("{$resource}.index");
                        Route::post("/{$resource}", [$controller, 'store'])
                            ->middleware("permission:{$resource}.create")->name("{$resource}.store");
                        Route::get("/{$resource}/{{$param}}", [$controller, 'show'])
                            ->middleware("permission:{$resource}.view")->name("{$resource}.show");
                        Route::put("/{$resource}/{{$param}}", [$controller, 'update'])
                            ->middleware("permission:{$resource}.update")->name("{$resource}.update");
                        Route::delete("/{$resource}/{{$param}}", [$controller, 'destroy'])
                            ->middleware("permission:{$resource}.delete")->name("{$resource}.destroy");
                        if ($resource !== 'countries') {
                            Route::post("/{$resource}/{{$param}}/set-default", [$controller, 'setDefault'])
                                ->middleware("permission:{$resource}.update")->name("{$resource}.set-default");
                        }
                    }

                    Route::get('/notification-templates', [AdminNotificationTemplateController::class, 'index'])
                        ->middleware('permission:notification-templates.view')->name('notification-templates.index');
                    Route::post('/notification-templates', [AdminNotificationTemplateController::class, 'store'])
                        ->middleware('permission:notification-templates.create')->name('notification-templates.store');
                    Route::get('/notification-templates/{notificationTemplate}', [AdminNotificationTemplateController::class, 'show'])
                        ->middleware('permission:notification-templates.view')->name('notification-templates.show');
                    Route::put('/notification-templates/{notificationTemplate}', [AdminNotificationTemplateController::class, 'update'])
                        ->middleware('permission:notification-templates.update')->name('notification-templates.update');
                    Route::delete('/notification-templates/{notificationTemplate}', [AdminNotificationTemplateController::class, 'destroy'])
                        ->middleware('permission:notification-templates.delete')->name('notification-templates.destroy');

                    Route::get('/translations', [AdminTranslationController::class, 'index'])
                        ->middleware('permission:translations.view')->name('translations.index');
                    Route::put('/translations', [AdminTranslationController::class, 'update'])
                        ->middleware('permission:translations.update')->name('translations.update');
                    Route::delete('/translations', [AdminTranslationController::class, 'destroy'])
                        ->middleware('permission:translations.update')->name('translations.destroy');

                    // Astrology engine admin (Phase 5)
                    Route::get('/astrology/settings', [AdminAstrologyApiController::class, 'settings'])
                        ->middleware('permission:astrology.admin.view')->name('astrology.settings');
                    Route::put('/astrology/settings', [AdminAstrologyApiController::class, 'updateSettings'])
                        ->middleware('permission:astrology.admin.update')->name('astrology.settings.update');
                    Route::get('/astrology/logs', [AdminAstrologyApiController::class, 'logs'])
                        ->middleware('permission:astrology.admin.view')->name('astrology.logs');
                    Route::get('/horoscope', [AdminAstrologyApiController::class, 'horoscopeIndex'])
                        ->middleware('permission:horoscope.view')->name('horoscope.index');
                    Route::post('/horoscope', [AdminAstrologyApiController::class, 'horoscopeStore'])
                        ->middleware('permission:horoscope.create')->name('horoscope.store');
                    Route::put('/horoscope/{horoscope}', [AdminAstrologyApiController::class, 'horoscopeUpdate'])
                        ->middleware('permission:horoscope.update')->name('horoscope.update');
                    Route::delete('/horoscope/{horoscope}', [AdminAstrologyApiController::class, 'horoscopeDestroy'])
                        ->middleware('permission:horoscope.delete')->name('horoscope.destroy');

                    Route::prefix('ai')->name('ai.')->group(function () {
                        Route::get('/settings', [AdminAiApiController::class, 'settings'])
                            ->middleware('permission:ai.admin.view')->name('settings');
                        Route::put('/settings', [AdminAiApiController::class, 'updateSettings'])
                            ->middleware('permission:ai.admin.update')->name('settings.update');
                        Route::get('/plans', [AdminAiApiController::class, 'plans'])
                            ->middleware('permission:ai.admin.view')->name('plans');
                        Route::post('/plans', [AdminAiApiController::class, 'storePlan'])
                            ->middleware('permission:ai.admin.update')->name('plans.store');
                        Route::put('/plans/{plan}', [AdminAiApiController::class, 'updatePlan'])
                            ->middleware('permission:ai.admin.update')->name('plans.update');
                        Route::delete('/plans/{plan}', [AdminAiApiController::class, 'destroyPlan'])
                            ->middleware('permission:ai.admin.update')->name('plans.destroy');
                        Route::get('/usage', [AdminAiApiController::class, 'usage'])
                            ->middleware('permission:ai.admin.view')->name('usage');
                    });

                    Route::get('/live', [AdminLiveApiController::class, 'index'])->middleware('permission:live.admin.view,live.moderate')->name('live.index');
                    Route::get('/live/{live}', [AdminLiveApiController::class, 'show'])->whereNumber('live')->middleware('permission:live.admin.view,live.moderate')->name('live.show');
                    Route::post('/live/{live}/force-end', [AdminLiveApiController::class, 'forceEnd'])->whereNumber('live')->middleware('permission:live.admin.update,live.moderate')->name('live.force-end');
                    Route::post('/live/{live}/cancel', [AdminLiveApiController::class, 'cancel'])->whereNumber('live')->middleware('permission:live.admin.update,live.moderate')->name('live.cancel');
                    Route::delete('/live/{live}/messages/{message}', [AdminLiveApiController::class, 'deleteMessage'])->whereNumber(['live', 'message'])->middleware('permission:live.admin.update,live.moderate')->name('live.messages.destroy');
                    Route::post('/live/{live}/replay', [AdminLiveApiController::class, 'attachReplay'])->whereNumber('live')->middleware('permission:live.admin.update')->name('live.replay.attach');
                    Route::get('/gifts', [AdminGiftApiController::class, 'index'])->middleware('permission:gifts.admin.view')->name('gifts.index');
                    Route::post('/gifts', [AdminGiftApiController::class, 'store'])->middleware('permission:gifts.admin.update')->name('gifts.store');
                    Route::put('/gifts/commission', [AdminGiftApiController::class, 'updateCommission'])->middleware('permission:gifts.admin.update')->name('gifts.commission');
                    Route::put('/gifts/{gift}', [AdminGiftApiController::class, 'update'])->whereNumber('gift')->middleware('permission:gifts.admin.update')->name('gifts.update');
                    Route::delete('/gifts/{gift}', [AdminGiftApiController::class, 'destroy'])->whereNumber('gift')->middleware('permission:gifts.admin.update')->name('gifts.destroy');

                    Route::get('/stories', [AdminStoryApiController::class, 'index'])
                        ->middleware('permission:stories.admin.view')->name('stories.index');
                    Route::post('/stories/{story}/approve', [AdminStoryApiController::class, 'approve'])
                        ->middleware('permission:stories.moderate')->name('stories.approve');
                    Route::post('/stories/{story}/reject', [AdminStoryApiController::class, 'reject'])
                        ->middleware('permission:stories.moderate')->name('stories.reject');
                    Route::post('/stories/{story}/remove', [AdminStoryApiController::class, 'remove'])
                        ->middleware('permission:stories.moderate')->name('stories.remove');

                    // Phase 7 e-Puja admin.
                    Route::prefix('puja')->name('puja.')->group(function () {
                        Route::get('/reports', [AdminPujaApiController::class, 'reports'])
                            ->middleware('permission:puja.reports.view')->name('reports');
                        Route::get('/bookings', [AdminPujaApiController::class, 'bookings'])
                            ->middleware('permission:puja.bookings.view')->name('bookings');
                        Route::get('/catalog', [AdminPujaApiController::class, 'catalog'])
                            ->middleware('permission:puja.catalog.manage')->name('catalog');
                        Route::post('/categories', [AdminPujaApiController::class, 'storeCategory'])
                            ->middleware('permission:puja.catalog.manage')->name('categories.store');
                        Route::put('/categories/{category}', [AdminPujaApiController::class, 'updateCategory'])->whereNumber('category')
                            ->middleware('permission:puja.catalog.manage')->name('categories.update');
                        Route::delete('/categories/{category}', [AdminPujaApiController::class, 'destroyCategory'])->whereNumber('category')
                            ->middleware('permission:puja.catalog.manage')->name('categories.destroy');
                        Route::post('/services', [AdminPujaApiController::class, 'storeService'])
                            ->middleware('permission:puja.catalog.manage')->name('services.store');
                        Route::put('/services/{service}', [AdminPujaApiController::class, 'updateService'])->whereNumber('service')
                            ->middleware('permission:puja.catalog.manage')->name('services.update');
                        Route::delete('/services/{service}', [AdminPujaApiController::class, 'destroyService'])->whereNumber('service')
                            ->middleware('permission:puja.catalog.manage')->name('services.destroy');
                        Route::post('/services/{service}/packages', [AdminPujaApiController::class, 'storePackage'])->whereNumber('service')
                            ->middleware('permission:puja.catalog.manage')->name('packages.store');
                        Route::put('/packages/{package}', [AdminPujaApiController::class, 'updatePackage'])->whereNumber('package')
                            ->middleware('permission:puja.catalog.manage')->name('packages.update');
                        Route::delete('/packages/{package}', [AdminPujaApiController::class, 'destroyPackage'])->whereNumber('package')
                            ->middleware('permission:puja.catalog.manage')->name('packages.destroy');
                        Route::post('/services/{service}/addons', [AdminPujaApiController::class, 'storeAddon'])->whereNumber('service')
                            ->middleware('permission:puja.catalog.manage')->name('addons.store');
                        Route::put('/addons/{addon}', [AdminPujaApiController::class, 'updateAddon'])->whereNumber('addon')
                            ->middleware('permission:puja.catalog.manage')->name('addons.update');
                        Route::delete('/addons/{addon}', [AdminPujaApiController::class, 'destroyAddon'])->whereNumber('addon')
                            ->middleware('permission:puja.catalog.manage')->name('addons.destroy');
                        Route::get('/providers', [AdminPujaApiController::class, 'providers'])
                            ->middleware('permission:puja.providers.view')->name('providers');
                        Route::post('/providers/{provider}/review', [AdminPujaApiController::class, 'reviewProvider'])->whereNumber('provider')
                            ->middleware('permission:puja.providers.review')->name('providers.review');
                        Route::post('/bookings/{uuid}/assign', [AdminPujaApiController::class, 'assign'])
                            ->middleware('permission:puja.bookings.manage')->name('bookings.assign');
                        Route::post('/bookings/{uuid}/auto-assign', [AdminPujaApiController::class, 'autoAssign'])
                            ->middleware('permission:puja.bookings.manage')->name('bookings.auto-assign');
                        Route::post('/bookings/{uuid}/start', [AdminPujaApiController::class, 'start'])
                            ->middleware('permission:puja.bookings.manage')->name('bookings.start');
                        Route::post('/bookings/{uuid}/cancel', [AdminPujaApiController::class, 'cancel'])
                            ->middleware('permission:puja.bookings.manage')->name('bookings.cancel');
                        Route::post('/bookings/{uuid}/refund', [AdminPujaApiController::class, 'refund'])
                            ->middleware('permission:puja.refunds.manage')->name('bookings.refund');
                        Route::post('/bookings/{uuid}/resolve-dispute', [AdminPujaApiController::class, 'resolveDispute'])
                            ->middleware('permission:puja.disputes.resolve')->name('bookings.resolve-dispute');
                    });

// Phase 8 AstroShop admin.
                    Route::prefix('shop')->name('shop.')->group(function () {
                        Route::get('/reports', [AdminShopApiController::class, 'reports'])
                            ->middleware('permission:shop.reports.view')->name('reports');
                        Route::get('/vendors', [AdminShopApiController::class, 'vendors'])
                            ->middleware('permission:shop.vendors.view')->name('vendors');
                        Route::post('/vendors/{vendor}/review', [AdminShopApiController::class, 'reviewVendor'])->whereNumber('vendor')
                            ->middleware('permission:shop.vendors.review')->name('vendors.review');
                        Route::put('/vendors/{vendor}/commission', [AdminShopApiController::class, 'vendorCommission'])->whereNumber('vendor')
                            ->middleware('permission:shop.settings.manage')->name('vendors.commission');
                        Route::get('/products', [AdminShopApiController::class, 'products'])
                            ->middleware('permission:shop.catalog.manage')->name('products');
                        Route::post('/products/{product}/moderate', [AdminShopApiController::class, 'moderateProduct'])->whereNumber('product')
                            ->middleware('permission:shop.catalog.manage')->name('products.moderate');
                        Route::get('/categories', [AdminShopApiController::class, 'categories'])
                            ->middleware('permission:shop.catalog.manage')->name('categories');
                        Route::post('/categories', [AdminShopApiController::class, 'storeCategory'])
                            ->middleware('permission:shop.catalog.manage')->name('categories.store');
                        Route::put('/categories/{category}', [AdminShopApiController::class, 'updateCategory'])->whereNumber('category')
                            ->middleware('permission:shop.catalog.manage')->name('categories.update');
                        Route::delete('/categories/{category}', [AdminShopApiController::class, 'destroyCategory'])->whereNumber('category')
                            ->middleware('permission:shop.catalog.manage')->name('categories.destroy');
                        Route::get('/orders', [AdminShopApiController::class, 'orders'])
                            ->middleware('permission:shop.orders.view')->name('orders');
                        Route::post('/sub-orders/{uuid}/transition', [AdminShopApiController::class, 'transitionSubOrder'])
                            ->middleware('permission:shop.orders.manage')->name('sub-orders.transition');
                        Route::post('/orders/{uuid}/cancel', [AdminShopApiController::class, 'cancelOrder'])
                            ->middleware('permission:shop.orders.manage')->name('orders.cancel');
                        Route::post('/orders/{uuid}/refund', [AdminShopApiController::class, 'refundOrder'])
                            ->middleware('permission:shop.refunds.manage')->name('orders.refund');
                        Route::post('/orders/{uuid}/collect-cod', [AdminShopApiController::class, 'collectCod'])
                            ->middleware('permission:shop.orders.manage')->name('orders.collect-cod');
                        Route::get('/returns', [AdminShopApiController::class, 'returns'])
                            ->middleware('permission:shop.returns.manage')->name('returns');
                        Route::post('/returns/{return}/review', [AdminShopApiController::class, 'reviewReturn'])->whereNumber('return')
                            ->middleware('permission:shop.returns.manage')->name('returns.review');
                        Route::get('/coupons', [AdminShopApiController::class, 'coupons'])
                            ->middleware('permission:shop.coupons.manage')->name('coupons');
                        Route::post('/coupons', [AdminShopApiController::class, 'storeCoupon'])
                            ->middleware('permission:shop.coupons.manage')->name('coupons.store');
                        Route::put('/coupons/{coupon}', [AdminShopApiController::class, 'updateCoupon'])->whereNumber('coupon')
                            ->middleware('permission:shop.coupons.manage')->name('coupons.update');
                        Route::delete('/coupons/{coupon}', [AdminShopApiController::class, 'destroyCoupon'])->whereNumber('coupon')
                            ->middleware('permission:shop.coupons.manage')->name('coupons.destroy');
                        Route::get('/settings', [AdminShopApiController::class, 'settings'])
                            ->middleware('permission:shop.settings.manage')->name('settings');
                        Route::put('/settings', [AdminShopApiController::class, 'updateSettings'])
                            ->middleware('permission:shop.settings.manage')->name('settings.update');
                        Route::put('/variants/{variant}/inventory', [AdminShopApiController::class, 'adjustInventory'])->whereNumber('variant')
                            ->middleware('permission:shop.orders.manage')->name('variants.inventory');
                    });


                    // Phase 9 Courses admin.
                    Route::prefix('courses')->name('courses.')->group(function () {
                        Route::get('/reports', [AdminCourseApiController::class, 'reports'])
                            ->middleware('permission:courses.reports.view')->name('reports');
                        Route::get('/instructors', [AdminCourseApiController::class, 'instructors'])
                            ->middleware('permission:courses.instructors.view')->name('instructors');
                        Route::post('/instructors/{instructor}/review', [AdminCourseApiController::class, 'reviewInstructor'])->whereNumber('instructor')
                            ->middleware('permission:courses.instructors.review')->name('instructors.review');
                        Route::put('/instructors/{instructor}/commission', [AdminCourseApiController::class, 'instructorCommission'])->whereNumber('instructor')
                            ->middleware('permission:courses.settings.manage')->name('instructors.commission');
                        Route::get('/courses', [AdminCourseApiController::class, 'courses'])
                            ->middleware('permission:courses.catalog.manage')->name('courses.index');
                        Route::post('/courses/{course}/review', [AdminCourseApiController::class, 'reviewCourse'])->whereNumber('course')
                            ->middleware('permission:courses.catalog.manage')->name('courses.review');
                        Route::get('/categories', [AdminCourseApiController::class, 'categories'])
                            ->middleware('permission:courses.catalog.manage')->name('categories');
                        Route::post('/categories', [AdminCourseApiController::class, 'storeCategory'])
                            ->middleware('permission:courses.catalog.manage')->name('categories.store');
                        Route::put('/categories/{category}', [AdminCourseApiController::class, 'updateCategory'])->whereNumber('category')
                            ->middleware('permission:courses.catalog.manage')->name('categories.update');
                        Route::delete('/categories/{category}', [AdminCourseApiController::class, 'destroyCategory'])->whereNumber('category')
                            ->middleware('permission:courses.catalog.manage')->name('categories.destroy');
                        Route::get('/enrollments', [AdminCourseApiController::class, 'enrollments'])
                            ->middleware('permission:courses.enrollments.view')->name('enrollments');
                        Route::post('/enrollments/{uuid}/refund', [AdminCourseApiController::class, 'refundEnrollment'])
                            ->middleware('permission:courses.refunds.manage')->name('enrollments.refund');
                        Route::get('/reviews', [AdminCourseApiController::class, 'reviews'])
                            ->middleware('permission:courses.reviews.moderate')->name('reviews');
                        Route::post('/reviews/{review}/moderate', [AdminCourseApiController::class, 'moderateReview'])->whereNumber('review')
                            ->middleware('permission:courses.reviews.moderate')->name('reviews.moderate');
                        Route::get('/settings', [AdminCourseApiController::class, 'settings'])
                            ->middleware('permission:courses.settings.manage')->name('settings');
                        Route::put('/settings', [AdminCourseApiController::class, 'updateSettings'])
                            ->middleware('permission:courses.settings.manage')->name('settings.update');
                    });


                    // Phase 10 admin.
                    Route::get('/cms/pages', [Phase10ApiController::class, 'adminPages'])->middleware('permission:cms.pages.view')->name('cms.pages');
                    Route::post('/cms/pages', [Phase10ApiController::class, 'adminStorePage'])->middleware('permission:cms.pages.update')->name('cms.pages.store');
                    Route::put('/cms/pages/{page}', [Phase10ApiController::class, 'adminUpdatePage'])->whereNumber('page')->middleware('permission:cms.pages.update')->name('cms.pages.update');
                    Route::post('/cms/pages/{page}/publish', [Phase10ApiController::class, 'adminPublishPage'])->whereNumber('page')->middleware('permission:cms.publish')->name('cms.pages.publish');
                    Route::get('/blog', [Phase10ApiController::class, 'adminBlog'])->middleware('permission:blog.view')->name('blog.index');
                    Route::post('/blog', [Phase10ApiController::class, 'adminStorePost'])->middleware('permission:blog.create')->name('blog.store');
                    Route::put('/blog/{post}', [Phase10ApiController::class, 'adminUpdatePost'])->whereNumber('post')->middleware('permission:blog.update')->name('blog.update');
                    Route::post('/blog/{post}/transition', [Phase10ApiController::class, 'adminTransitionPost'])->whereNumber('post')->middleware('permission:blog.update')->name('blog.transition');
                    Route::get('/banners', [Phase10ApiController::class, 'adminBanners'])->middleware('permission:marketing.banners.manage')->name('banners.index');
                    Route::post('/banners', [Phase10ApiController::class, 'adminStoreBanner'])->middleware('permission:marketing.banners.manage')->name('banners.store');
                    Route::put('/banners/{banner}', [Phase10ApiController::class, 'adminUpdateBanner'])->whereNumber('banner')->middleware('permission:marketing.banners.manage')->name('banners.update');
                    Route::delete('/banners/{banner}', [Phase10ApiController::class, 'adminDestroyBanner'])->whereNumber('banner')->middleware('permission:marketing.banners.manage')->name('banners.destroy');
                    Route::get('/marketing/coupons', [Phase10ApiController::class, 'adminCoupons'])->middleware('permission:marketing.coupons.manage')->name('marketing.coupons');
                    Route::post('/marketing/coupons', [Phase10ApiController::class, 'adminStoreCoupon'])->middleware('permission:marketing.coupons.manage')->name('marketing.coupons.store');
                    Route::put('/marketing/coupons/{coupon}', [Phase10ApiController::class, 'adminUpdateCoupon'])->whereNumber('coupon')->middleware('permission:marketing.coupons.manage')->name('marketing.coupons.update');
                    Route::get('/marketing/referrals', [Phase10ApiController::class, 'adminReferrals'])->middleware('permission:marketing.referrals.view')->name('marketing.referrals');
                    Route::post('/marketing/referrals/{referral}/approve', [Phase10ApiController::class, 'adminApproveReferral'])->whereNumber('referral')->middleware('permission:marketing.referrals.manage')->name('marketing.referrals.approve');
                    Route::post('/marketing/referrals/{referral}/void', [Phase10ApiController::class, 'adminVoidReferral'])->whereNumber('referral')->middleware('permission:marketing.referrals.manage')->name('marketing.referrals.void');
                    Route::get('/marketing/memberships', [Phase10ApiController::class, 'adminMemberships'])->middleware('permission:marketing.memberships.manage')->name('marketing.memberships');
                    Route::post('/marketing/membership-plans', [Phase10ApiController::class, 'adminStorePlan'])->middleware('permission:marketing.memberships.manage')->name('marketing.plans.store');
                    Route::put('/marketing/membership-plans/{plan}', [Phase10ApiController::class, 'adminUpdatePlan'])->whereNumber('plan')->middleware('permission:marketing.memberships.manage')->name('marketing.plans.update');
                    Route::get('/support/tickets', [Phase10ApiController::class, 'adminSupport'])->middleware('permission:support.tickets.view')->name('support.tickets');
                    Route::get('/support/tickets/{uuid}', [Phase10ApiController::class, 'adminSupportShow'])->middleware('permission:support.tickets.view')->name('support.show');
                    Route::post('/support/tickets/{uuid}/reply', [Phase10ApiController::class, 'adminSupportReply'])->middleware('permission:support.tickets.manage')->name('support.reply');
                    Route::put('/support/tickets/{uuid}', [Phase10ApiController::class, 'adminSupportUpdate'])->middleware('permission:support.tickets.manage')->name('support.update');
                    Route::get('/analytics', [Phase10ApiController::class, 'adminAnalytics'])->middleware('permission:analytics.view')->name('analytics.index');
                    Route::get('/notifications/deliveries', [Phase10ApiController::class, 'adminDeliveries'])->middleware('permission:notifications.deliveries.view')->name('notifications.deliveries');
                    Route::post('/notifications/deliveries/{delivery}/retry', [Phase10ApiController::class, 'adminRetryDelivery'])->whereNumber('delivery')->middleware('permission:notifications.deliveries.view')->name('notifications.deliveries.retry');

                    // Consultations admin (Phase 4)
                    Route::prefix('consultations')->name('consultations.')->group(function () {
                        Route::get('/', [AdminConsultationApiController::class, 'index'])
                            ->middleware('permission:consultations.view,consultations.manage')->name('index');
                        Route::get('/disputes', [AdminConsultationApiController::class, 'disputes'])
                            ->middleware('permission:consultations.view,consultations.manage')->name('disputes.index');
                        Route::post('/disputes/{dispute}/resolve', [AdminConsultationApiController::class, 'resolveDispute'])
                            ->middleware('permission:consultations.disputes.resolve,consultations.manage')->name('disputes.resolve');
                        Route::get('/report', [AdminConsultationApiController::class, 'report'])
                            ->middleware('permission:consultations.billing.view,consultations.manage')->name('report');
                        Route::get('/{uuid}', [AdminConsultationApiController::class, 'show'])
                            ->middleware('permission:consultations.view,consultations.manage')->name('show');
                        Route::post('/{uuid}/adjust', [AdminConsultationApiController::class, 'adjust'])
                            ->middleware('permission:consultations.adjust')->name('adjust');
                    });
                });
        });
    });
});
