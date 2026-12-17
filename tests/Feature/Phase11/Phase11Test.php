<?php

use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Astrologers\Models\Specialization;
use App\Modules\Astrologers\Services\PricingEngine;
use App\Modules\Identity\Services\TwoFactorService;
use App\Modules\Notifications\Models\PushSubscription;
use App\Modules\Notifications\Services\NotificationDeliveryService;
use App\Modules\Notifications\Services\WebPushSender;
use App\Modules\Platform\Services\PublicDataCache;
use App\Modules\Settings\Services\SettingsService;
use Database\Seeders\Phase10Seeder;
use Database\Seeders\Phase11Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed([Phase10Seeder::class, Phase11Seeder::class]);
});

function p11User(string $role = 'customer'): User
{
    $user = User::factory()->create(['password' => 'password123']);
    $user->assignRole($role);

    return $user;
}

/** Enroll + confirm MFA, returning [secret, recoveryCodes]. */
function p11EnableMfa(User $user): array
{
    $svc = app(TwoFactorService::class);
    $enrollment = $svc->beginEnrollment($user);
    $code = $svc->codeForTimestep($enrollment['secret'], intdiv(time(), 30));
    $codes = $svc->confirmEnrollment($user->fresh(), $code);
    expect($codes)->not->toBeNull()->toHaveCount(8);
    // Confirm consumed the current timestep; reset replay marker so the
    // test's login challenge can use a fresh code from the same window.
    $user->fresh()->forceFill(['two_factor_last_timestep' => null])->save();

    return [$enrollment['secret'], $codes];
}

// ---- PWA ----

test('manifest is complete and every icon exists at its declared size', function () {
    $manifest = $this->getJson('/manifest.webmanifest')->assertOk()->json();
    expect($manifest['name'])->not->toBeEmpty()
        ->and($manifest['short_name'])->not->toBeEmpty()
        ->and($manifest['display'])->toBe('standalone')
        ->and($manifest['start_url'])->toBe('/')
        ->and($manifest['theme_color'])->toBe('#11152C')
        ->and($manifest['background_color'])->not->toBeEmpty()
        ->and($manifest['shortcuts'])->toHaveCount(4);
    $purposes = collect($manifest['icons'])->pluck('purpose');
    expect($purposes)->toContain('maskable')->toContain('any');
    foreach ($manifest['icons'] as $icon) {
        $path = public_path(ltrim($icon['src'], '/'));
        expect(file_exists($path))->toBeTrue();
        [$w, $h] = getimagesize($path);
        expect("{$w}x{$h}")->toBe($icon['sizes']);
    }
    expect(file_exists(public_path('offline.html')))->toBeTrue()
        ->and(file_get_contents(public_path('offline.html')))->toContain('#11152C');
});

test('service worker denylist mirrors config and behavior harness passes', function () {
    $sw = file_get_contents(public_path('sw.js'));
    foreach (config('pwa.denylist') as $entry) {
        expect($sw)->toContain("'{$entry}'");
    }
    foreach (config('pwa.public_pages') as $entry) {
        expect($sw)->toContain("'{$entry}'");
    }
    expect($sw)->toContain('PURGE_PAGES')->toContain('SKIP_WAITING')
        ->toContain("request.headers.get('Authorization')")
        ->toContain("request.headers.get('X-Inertia')")
        ->toContain('X-PWA-Cacheable');
    $node = trim((string) shell_exec('command -v node'));
    if ($node !== '') {
        $out = shell_exec('node '.escapeshellarg(base_path('scripts/test-sw.mjs')).' 2>&1');
        expect($out)->toContain('all assertions passed');
    }
});

// ---- Security headers / cache policy ----

test('security headers present; guest public cacheable, authenticated no-store', function () {
    $guest = $this->get('/astrologers')->assertOk();
    $guest->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('X-PWA-Cacheable', 'public');
    expect($guest->headers->get('Content-Security-Policy-Report-Only'))
        ->toContain("default-src 'self'")->toContain("frame-ancestors 'none'")
        ->toContain('youtube');
    expect($guest->headers->get('Permissions-Policy'))->toContain('camera=(self)');

    $user = p11User();
    $auth = $this->actingAs($user)->get('/astrologers')->assertOk();
    expect($auth->headers->get('Cache-Control'))->toContain('no-store')
        ->and($auth->headers->has('X-PWA-Cacheable'))->toBeFalse();

    // Private page as guest redirects and is never marked cacheable.
    $private = $this->get('/wallet');
    expect($private->headers->has('X-PWA-Cacheable'))->toBeFalse();
});

test('health endpoint expanded without secret leakage', function () {
    $response = $this->getJson('/api/v1/health')->assertOk();
    $data = $response->json('data');
    expect($data['status'])->toBe('ok')
        ->and($data)->toHaveKeys(['database', 'redis', 'cache', 'queue', 'storage'])
        ->and($data['database'])->toBe('ok')
        ->and($data['cache'])->toBe('ok')
        ->and($data['storage'])->toBe('ok');
    $body = $response->getContent();
    expect($body)->not->toContain('password')->not->toContain('DB_HOST')
        ->not->toContain((string) config('app.key'));
});

// ---- Push ----

test('push subscription authorization: own only, validated keys, unsubscribe', function () {
    $endpoint = 'https://push.example.com/sub/abc';
    $keys = ['p256dh' => str_repeat('A', 87), 'auth' => str_repeat('B', 22)];

    $this->postJson('/api/v1/notifications/push-subscribe', ['endpoint' => $endpoint, 'keys' => $keys])
        ->assertUnauthorized();

    $alice = p11User();
    $bob = p11User();
    Sanctum::actingAs($alice);
    $this->postJson('/api/v1/notifications/push-subscribe', ['endpoint' => 'http://insecure.example/x', 'keys' => $keys])
        ->assertUnprocessable();
    $this->postJson('/api/v1/notifications/push-subscribe', ['endpoint' => $endpoint])
        ->assertUnprocessable();
    $this->postJson('/api/v1/notifications/push-subscribe', ['endpoint' => $endpoint, 'keys' => $keys])
        ->assertCreated();
    expect(PushSubscription::count())->toBe(1);

    // Bob cannot remove Alice's subscription.
    Sanctum::actingAs($bob);
    $this->postJson('/api/v1/notifications/push-unsubscribe', ['endpoint' => $endpoint])
        ->assertOk()->assertJsonPath('data.removed', 0);
    expect(PushSubscription::count())->toBe(1);

    Sanctum::actingAs($alice);
    $this->postJson('/api/v1/notifications/push-unsubscribe', ['endpoint' => $endpoint])
        ->assertOk()->assertJsonPath('data.removed', 1);
    expect(PushSubscription::count())->toBe(0);
});

test('web push crypto: payload decrypts with receiver keys and VAPID JWT verifies', function () {
    $sender = new WebPushSender;
    $vapid = WebPushSender::generateVapidKeys();

    // Receiver (browser) keypair + auth secret.
    $receiver = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    $details = openssl_pkey_get_details($receiver);
    $receiverPublic = "\x04".str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT)
        .str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT);
    $authSecret = random_bytes(16);

    $plaintext = json_encode(['title' => 'Namaste', 'body' => 'Your consultation starts soon', 'url' => '/consultations']);
    $body = $sender->encryptPayload($plaintext, $receiverPublic, $authSecret);

    // Decrypt per RFC 8291/8188 as the browser would.
    $salt = substr($body, 0, 16);
    $serverPublic = substr($body, 21, 65);
    $ciphertext = substr($body, 86);
    $shared = openssl_pkey_derive(WebPushSender::publicKeyPem($serverPublic), $receiver, 32);
    $hkdf = function (string $prk, string $info, int $len): string {
        $out = '';
        $block = '';
        for ($i = 1; strlen($out) < $len; $i++) {
            $block = hash_hmac('sha256', $block.$info.chr($i), $prk, true);
            $out .= $block;
        }

        return substr($out, 0, $len);
    };
    $prkKey = hash_hmac('sha256', $shared, $authSecret, true);
    $ikm = $hkdf($prkKey, "WebPush: info\x00".$receiverPublic.$serverPublic, 32);
    $prk = hash_hmac('sha256', $ikm, $salt, true);
    $cek = $hkdf($prk, "Content-Encoding: aes128gcm\x00", 16);
    $nonce = $hkdf($prk, "Content-Encoding: nonce\x00", 12);
    $decrypted = openssl_decrypt(substr($ciphertext, 0, -16), 'aes-128-gcm', $cek,
        OPENSSL_RAW_DATA, $nonce, substr($ciphertext, -16));
    expect($decrypted)->toBe($plaintext."\x02");

    // VAPID JWT signature verifies against the public key.
    $jwt = $sender->vapidJwt('https://push.example.com', $vapid['public_key'], $vapid['private_key'], 'mailto:ops@example.com');
    [$h, $c, $sig] = explode('.', $jwt);
    $raw = WebPushSender::base64UrlDecode($sig);
    expect(strlen($raw))->toBe(64);
    $claims = json_decode(WebPushSender::base64UrlDecode($c), true);
    expect($claims['aud'])->toBe('https://push.example.com')
        ->and($claims['sub'])->toBe('mailto:ops@example.com')
        ->and($claims['exp'])->toBeGreaterThan(time());
    // raw r||s -> DER for openssl_verify
    $derInt = fn ($v) => "\x02".chr(strlen($v = ltrim($v, "\0") ?: "\0") + (ord($v[0]) & 0x80 ? 1 : 0))
        .(ord($v[0]) & 0x80 ? "\0" : '').$v;
    $derBody = $derInt(substr($raw, 0, 32)).$derInt(substr($raw, 32));
    $der = "\x30".chr(strlen($derBody)).$derBody;
    $verified = openssl_verify("$h.$c", $der,
        WebPushSender::publicKeyPem(WebPushSender::base64UrlDecode($vapid['public_key'])), OPENSSL_ALGO_SHA256);
    expect($verified)->toBe(1);
});

test('push delivery sends via sender, logs honestly, prunes gone subscriptions', function () {
    $user = p11User();
    $vapid = WebPushSender::generateVapidKeys();
    $settings = app(SettingsService::class);
    foreach ([
        'notifications.push_enabled' => true,
        'notifications.push_vapid_public_key' => $vapid['public_key'],
        'notifications.push_vapid_private_key' => $vapid['private_key'],
        'notifications.push_vapid_subject' => 'mailto:ops@example.com',
    ] as $key => $value) {
        $settings->set($key, $value);
    }
    $settings->forgetCache();

    $receiver = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    $details = openssl_pkey_get_details($receiver);
    $public = "\x04".str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT)
        .str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT);
    $keys = ['p256dh' => WebPushSender::base64UrlEncode($public),
        'auth' => WebPushSender::base64UrlEncode(random_bytes(16))];

    $service = app(NotificationDeliveryService::class);
    $service->subscribePush($user, 'https://push.example.com/ok', $keys);
    Http::fake(['push.example.com/*' => Http::sequence()->push('', 201)->push('', 410)]);
    $delivery = $service->sendChannel($user, 'push', 'support_reply', 'support', [], '/support');
    expect($delivery->status)->toBe('sent');
    Http::assertSent(fn ($request) => str_starts_with($request->header('Authorization')[0] ?? '', 'vapid t=')
        && $request->header('Content-Encoding')[0] === 'aes128gcm');

    // 410 Gone prunes and the delivery fails honestly (no fake sent).
    $delivery = $service->sendChannel($user, 'push', 'support_reply', 'support', [], '/support');
    expect($delivery->status)->toBe('failed')
        ->and(PushSubscription::where('user_id', $user->id)->count())->toBe(0);
});

// ---- MFA ----

test('mfa enroll confirm, login challenge, replay protection, recovery code', function () {
    $user = p11User();
    $svc = app(TwoFactorService::class);

    // Web enrollment requires password.
    $this->actingAs($user)->post('/profile/security/mfa/enroll', ['password' => 'wrong'])
        ->assertSessionHasErrors('password');
    $this->actingAs($user)->post('/profile/security/mfa/enroll', ['password' => 'password123'])
        ->assertRedirect('/profile/security');
    $enrollment = session('mfa_enrollment');
    expect($enrollment['secret'])->not->toBeEmpty()
        ->and($enrollment['otpauth_uri'])->toStartWith('otpauth://totp/');
    // Secret is encrypted at rest.
    expect($user->fresh()->two_factor_secret)->not->toContain($enrollment['secret']);

    $code = $svc->codeForTimestep($enrollment['secret'], intdiv(time(), 30));
    $this->actingAs($user)->post('/profile/security/mfa/confirm', ['code' => '000000'])
        ->assertSessionHasErrors('code');
    $this->actingAs($user)->post('/profile/security/mfa/confirm', ['code' => $code])
        ->assertRedirect('/profile/security');
    $recovery = session('mfa_recovery_codes');
    expect($recovery)->toHaveCount(8)
        ->and($svc->isEnabled($user->fresh()))->toBeTrue();
    // Recovery codes hashed at rest.
    expect($user->fresh()->two_factor_recovery_codes)->not->toContain($recovery[0]);

    // Replay: the confirm code cannot be reused.
    expect($svc->verifyCode($user->fresh(), $code))->toBeFalse();

    // Login: password alone lands on the challenge, not authenticated.
    auth()->logout();
    $this->post('/login', ['email' => $user->email, 'password' => 'password123'])
        ->assertRedirect('/login/two-factor');
    $this->assertGuest();
    $this->post('/login/two-factor', ['code' => '000000'])->assertSessionHasErrors('code');
    $this->assertGuest();
    // Recovery code works once.
    $this->post('/login/two-factor', ['code' => $recovery[0]])->assertRedirect();
    $this->assertAuthenticatedAs($user);
    expect($svc->verifyRecoveryCode($user->fresh(), $recovery[0]))->toBeFalse();
});

test('mfa api login requires code; enforcement blocks admin until enrolled', function () {
    $admin = p11User('admin');
    $svc = app(TwoFactorService::class);

    // Enforcement on: admin area blocked (web redirect + API 403).
    app(SettingsService::class)->set('security.mfa_enforce_privileged', true);
    app(SettingsService::class)->forgetCache();
    $this->actingAs($admin)->get('/admin')->assertRedirect('/profile/security');
    Sanctum::actingAs($admin);
    $this->getJson('/api/v1/admin/settings')->assertForbidden()
        ->assertJsonPath('error.code', 'mfa_enrollment_required');

    // Enroll via API, then admin opens.
    $this->postJson('/api/v1/profile/security/mfa/enroll', ['password' => 'password123'])->assertOk();
    $enrollment = $svc->beginEnrollment($admin->fresh()); // fresh secret for test code
    $code = $svc->codeForTimestep($enrollment['secret'], intdiv(time(), 30));
    $this->postJson('/api/v1/profile/security/mfa/confirm', ['code' => $code])->assertOk();
    $admin->fresh()->forceFill(['two_factor_last_timestep' => null])->save();
    $this->getJson('/api/v1/admin/settings')->assertOk();

    // API login without code: 401, no token. With code: token.
    $this->postJson('/api/v1/auth/login', ['email' => $admin->email, 'password' => 'password123'])
        ->assertUnauthorized()->assertJsonPath('error.code', 'two_factor_required');
    $loginCode = $svc->codeForTimestep($enrollment['secret'], intdiv(time(), 30));
    $this->postJson('/api/v1/auth/login', [
        'email' => $admin->email, 'password' => 'password123', 'two_factor_code' => $loginCode,
    ])->assertOk()->assertJsonPath('data.token_type', 'Bearer');
});

test('two-factor endpoints are rate limited', function () {
    $user = p11User();
    p11EnableMfa($user);
    $statuses = [];
    for ($i = 0; $i < 7; $i++) {
        $statuses[] = $this->actingAs($user)
            ->post('/profile/security/mfa/confirm', ['code' => '000000'])->status();
    }
    expect($statuses)->toContain(429);
});

// ---- Performance / reliability ----

test('phase 11 indexes exist and migration is idempotent', function () {
    $expected = [
        'astrologer_profiles' => 'idx_astro_public_presence',
        'shop_products' => 'idx_shop_prod_status_cat',
        'courses' => 'idx_courses_status_cat',
        'puja_bookings' => 'idx_puja_book_user_status',
        'support_tickets' => 'idx_support_status_prio',
        'notification_deliveries' => 'idx_notif_deliv_user_chan',
        'blog_posts' => 'idx_blog_status_published',
        'payments' => 'idx_payments_user_status',
        'push_subscriptions' => 'idx_push_subs_user',
    ];
    foreach ($expected as $table => $index) {
        expect(collect(Schema::getIndexes($table))->pluck('name'))->toContain($index);
    }
    expect(Schema::hasColumn('users', 'two_factor_secret'))->toBeTrue();
    // Re-running up() is a no-op, not an error.
    $migration = require database_path('migrations/2026_12_17_000005_phase11_mfa_and_indexes.php');
    $migration->up();
    $migration->up();
    expect(true)->toBeTrue();
});

test('public data cache serves without queries and invalidates on change', function () {
    Specialization::create(['slug' => 'p11-spec', 'name_en' => 'P11 Spec', 'name_ne' => 'x', 'name_hi' => 'x',
        'is_active' => true, 'sort_order' => 99]);
    PublicDataCache::specializations(); // warm
    DB::enableQueryLog();
    $cached = PublicDataCache::specializations();
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();
    expect($queries)->toBe(0)
        ->and($cached->pluck('slug'))->toContain('p11-spec');

    Specialization::where('slug', 'p11-spec')->first()->update(['name_en' => 'Renamed']);
    expect(PublicDataCache::specializations()->firstWhere('slug', 'p11-spec')->name_en)->toBe('Renamed');
});

test('pricing resolve memoizes rules: repeat resolves issue no rule queries', function () {
    app(PricingEngine::class)->clearRulesMemo();
    $profile = new AstrologerProfile(['id' => 999001]);
    $profile->setRelation('pricing', collect());
    $engine = app(PricingEngine::class);
    $engine->resolve($profile, 'chat');
    DB::enableQueryLog();
    $engine->resolve($profile, 'chat');
    $engine->resolve($profile, 'chat');
    $ruleQueries = collect(DB::getQueryLog())
        ->filter(fn ($q) => str_contains($q['query'], 'pricing_rules'))->count();
    DB::disableQueryLog();
    expect($ruleQueries)->toBe(0);
});

test('backup and restore scripts pass syntax and dry-run', function () {
    foreach (['backup.sh', 'restore.sh', 'smoke.sh'] as $script) {
        $out = shell_exec('bash -n '.escapeshellarg(base_path("scripts/$script")).' 2>&1; echo EXIT:$?');
        expect($out)->toContain('EXIT:0');
    }
    $out = shell_exec('cd '.escapeshellarg(base_path()).' && BACKUP_DIR=/tmp/p11-backups bash scripts/backup.sh --dry-run 2>&1');
    expect($out)->toContain('[dry-run]')->toContain('Backup complete');
    $tmpDb = tempnam(sys_get_temp_dir(), 'p11db').'.sql.gz';
    $tmpStorage = tempnam(sys_get_temp_dir(), 'p11st').'.tar.gz';
    touch($tmpDb);
    touch($tmpStorage);
    $out = shell_exec('cd '.escapeshellarg(base_path()).' && bash scripts/restore.sh --dry-run '
        .escapeshellarg($tmpDb).' '.escapeshellarg($tmpStorage).' 2>&1');
    expect($out)->toContain('[dry-run]')->toContain('Restore complete');
    @unlink($tmpDb);
    @unlink($tmpStorage);
});

test('support attachment upload rejects non-document mime types', function () {
    $tmp = tempnam(sys_get_temp_dir(), 'p11evil');
    file_put_contents($tmp, "<?php echo 'x';");
    $file = new UploadedFile($tmp, 'evil.jpg', 'image/jpeg', null, true);
    $this->postJson('/contact', [
        'name' => 'Guest', 'email' => 'guest@example.com',
        'subject' => 'Help', 'message' => 'Hello',
        'attachments' => [$file],
    ])->assertUnprocessable()->assertJsonValidationErrors('attachments.0');
});

test('phase 11 seeder is idempotent and preserves admin edits', function () {
    app(SettingsService::class)->set('security.mfa_enforce_privileged', true);
    $this->seed(Phase11Seeder::class);
    $this->seed(Phase11Seeder::class);
    expect((bool) app(SettingsService::class)->get('security.mfa_enforce_privileged'))->toBeTrue();
});
