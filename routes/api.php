<?php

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
use App\Http\Controllers\Api\V1\OtpController;
use App\Http\Controllers\Api\V1\PasswordController;
use App\Http\Controllers\Api\V1\ProfileController;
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

    // Public astrologer marketplace (approved + active + visible only).
    Route::get('/astrologers', [AstrologerApiController::class, 'index'])->name('astrologers.index');
    Route::get('/astrologers/{slug}', [AstrologerApiController::class, 'show'])->name('astrologers.show');
    Route::get('/astrologers/{slug}/slots', [AstrologerApiController::class, 'slots'])->name('astrologers.slots');
    Route::get('/specializations', [AstrologerApiController::class, 'specializations'])->name('specializations.index');

    // Phase 5 public astrology: calculated panchang/muhurat + editorial horoscope.
    Route::get('/panchang', [AstrologyApiController::class, 'panchang'])->name('panchang');
    Route::get('/muhurat', [AstrologyApiController::class, 'muhurat'])->name('muhurat');
    Route::get('/horoscope/{period}/{sign}', [AstrologyApiController::class, 'horoscope'])->name('horoscope.show');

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

            // Permission-based admin area (staff with dashboard.admin.view
            // may enter; each route keeps its granular permission).
            Route::middleware('permission:dashboard.admin.view')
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
