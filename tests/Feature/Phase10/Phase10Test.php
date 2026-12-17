<?php

use App\Models\User;
use App\Modules\Cms\Models\BlogPost;
use App\Modules\Cms\Models\CmsPage;
use App\Modules\Cms\Models\HomepageBanner;
use App\Modules\Cms\Services\CmsService;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseCategory;
use App\Modules\Courses\Models\CourseInstructor;
use App\Modules\Courses\Services\CourseLearningService;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Marketing\Models\Membership;
use App\Modules\Marketing\Models\MembershipPlan;
use App\Modules\Marketing\Models\Referral;
use App\Modules\Marketing\Services\CouponEngine;
use App\Modules\Marketing\Services\MembershipService;
use App\Modules\Marketing\Services\ReferralService;
use App\Modules\Notifications\Models\NotificationDelivery;
use App\Modules\Notifications\Services\NotificationDeliveryService;
use App\Modules\Puja\Models\PujaBooking;
use App\Modules\Puja\Models\PujaCategory;
use App\Modules\Puja\Models\PujaService;
use App\Modules\Puja\Services\PujaBookingService;
use App\Modules\Shop\Models\Coupon;
use App\Modules\Support\Models\SupportTicket;
use Database\Seeders\CoursesSeeder;
use Database\Seeders\FinanceSeeder;
use Database\Seeders\Phase10Seeder;
use Database\Seeders\PujaSeeder;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed([FinanceSeeder::class, Phase10Seeder::class]);
});

function p10User(string $role = 'customer', int $fundPaisa = 0): User
{
    $user = User::factory()->create();
    $user->assignRole($role);
    if ($fundPaisa > 0) {
        $wallets = app(WalletService::class);
        $wallets->adjust($wallets->customerWallet($user), $fundPaisa, 'test funds', 'p10-fund-'.$user->id.'-'.uniqid());
    }
    return $user;
}

function p10Coupon(array $overrides = []): Coupon
{
    return Coupon::create(array_merge([
        'code' => 'TEST'.uniqid(), 'type' => 'percent', 'percent_bps' => 1000,
        'min_spend_paisa' => 0, 'is_active' => true, 'scopes' => ['all'],
    ], $overrides));
}

// ---- CMS ----
test('seeded policy pages are published drafts marked legal review; about/faq/contact render', function () {
    foreach (['terms', 'privacy', 'refund-policy', 'disclaimer'] as $slug) {
        $page = CmsPage::query()->where('slug', $slug)->first();
        expect($page)->not->toBeNull()
            ->and($page->needs_legal_review)->toBeTrue()
            ->and($page->body_en)->toContain('DRAFT');
        $this->get('/'.$slug)->assertOk()->assertSee('legal review required', false);
    }
    $this->get('/about')->assertOk();
    $this->get('/faq')->assertOk()->assertSee('How do I consult an astrologer?', false);
    $this->get('/contact')->assertOk();
    $this->get('/pages/does-not-exist')->assertNotFound();
});

test('cms draft is hidden publicly, publish permission enforced, versions recorded', function () {
    $content = p10User('content_manager');
    $admin = p10User('admin');
    $this->actingAs($content)->postJson('/admin/cms/pages', [
        'slug' => 'my-page', 'title_en' => 'My Page', 'body_en' => 'Hello', 'status' => 'draft',
    ])->assertCreated();
    $this->get('/pages/my-page')->assertNotFound();
    $page = CmsPage::query()->where('slug', 'my-page')->first();
    // Content manager cannot publish.
    $this->actingAs($content)->postJson('/admin/cms/pages/'.$page->id.'/publish')->assertForbidden();
    $this->actingAs($admin)->postJson('/admin/cms/pages/'.$page->id.'/publish', ['legal_reviewed' => true])->assertOk();
    $this->get('/pages/my-page')->assertOk();
    expect($page->versions()->count())->toBeGreaterThanOrEqual(2);
});

test('contact form creates support ticket in admin inbox, no fake email', function () {
    $this->postJson('/contact', [
        'name' => 'Guest One', 'email' => 'guest@example.com',
        'subject' => 'Help needed', 'message' => 'Please help',
    ])->assertCreated()->assertJsonPath('data.ticket.status', 'open');
    $ticket = SupportTicket::query()->first();
    expect($ticket->source)->toBe('contact')->and($ticket->guest_email)->toBe('guest@example.com');
    $agent = p10User('support_agent');
    $this->actingAs($agent)->get('/admin/support')->assertOk();
    Sanctum::actingAs($agent);
    $this->getJson('/api/v1/admin/support/tickets')->assertOk()
        ->assertJsonPath('data.tickets.0.reference', $ticket->reference);
});

// ---- Blog ----
test('blog workflow: content manager drafts/submits, only publisher approves/publishes/schedules', function () {
    $content = p10User('content_manager');
    $admin = p10User('admin');
    $this->actingAs($content)->postJson('/admin/blog', [
        'slug' => 'first-post', 'title_en' => 'First Post', 'body_en' => 'Body text',
    ])->assertCreated();
    $post = BlogPost::query()->where('slug', 'first-post')->first();
    expect($post->status)->toBe('draft');
    $this->get('/blog/first-post')->assertNotFound();
    $this->actingAs($content)->postJson('/admin/blog/'.$post->id.'/transition', ['to' => 'in_review'])->assertOk();
    // Content manager cannot approve/publish.
    $this->actingAs($content)->postJson('/admin/blog/'.$post->id.'/transition', ['to' => 'approved'])->assertForbidden();
    $this->actingAs($admin)->postJson('/admin/blog/'.$post->id.'/transition', ['to' => 'approved'])->assertOk();
    $this->actingAs($admin)->postJson('/admin/blog/'.$post->id.'/transition', ['to' => 'published'])->assertOk();
    $this->get('/blog')->assertOk()->assertSee('First Post', false);
    $this->get('/blog/first-post')->assertOk()->assertSee('Body text', false);
    $this->get('/blog/feed.xml')->assertOk()->assertSee('First Post', false);
    // Scheduled post in future hidden, due post becomes public.
    $scheduled = BlogPost::create(['slug' => 'future-post', 'title_en' => 'Future', 'body_en' => 'x',
        'status' => 'scheduled', 'scheduled_at' => now()->addDay(), 'published_at' => now()->addDay(), 'author_id' => $admin->id]);
    $this->get('/blog/future-post')->assertNotFound();
    $scheduled->update(['scheduled_at' => now()->subMinute(), 'published_at' => now()->subMinute()]);
    $this->get('/blog/future-post')->assertOk();
    expect($scheduled->fresh()->status)->toBe('published');
    // Invalid transition rejected.
    $this->actingAs($admin)->postJson('/admin/blog/'.$post->id.'/transition', ['to' => 'in_review'])->assertStatus(422);
});

test('no fake seeded blog posts or banners; homepage unchanged when empty, banner shows when added', function () {
    expect(BlogPost::count())->toBe(0)->and(HomepageBanner::count())->toBe(0);
    $this->get('/')->assertOk();
    $admin = p10User('admin');
    app(CmsService::class)->saveBanner($admin, [
        'placement' => 'announcement', 'title_en' => 'Festival offer', 'body_en' => 'This week',
        'cta_label_en' => 'See plans', 'cta_url' => '/membership', 'is_visible' => true,
    ]);
    $this->get('/')->assertOk()->assertSee('Festival offer', false);
    // Invalid CTA rejected.
    expect(fn () => app(CmsService::class)->saveBanner($admin, [
        'placement' => 'hero', 'title_en' => 'x', 'cta_url' => 'javascript:alert(1)',
    ]))->toThrow(InvalidArgumentException::class);
});

// ---- SEO ----
test('sitemap, robots, meta head, json-ld and noindex private areas', function () {
    BlogPost::create(['slug' => 'seo-post', 'title_en' => 'SEO Post', 'body_en' => 'Body',
        'status' => 'published', 'published_at' => now(), 'meta_description_en' => 'A description']);
    $this->get('/sitemap.xml')->assertOk()
        ->assertSee('/blog/seo-post', false)->assertSee('/about', false)
        ->assertSee('/horoscope/daily/aries', false)->assertSee('/astrologers', false);
    $robots = $this->get('/robots.txt')->assertOk();
    $robots->assertSee('Disallow: /admin', false)->assertSee('Sitemap:', false);
    $this->get('/blog/seo-post')->assertOk()
        ->assertSee('A description', false)
        ->assertSee('application/ld+json', false)
        ->assertSee('"@type":"Article"', false)
        ->assertSee('og:title', false)
        ->assertSee('rel="canonical"', false);
    $user = p10User();
    $response = $this->actingAs($user)->get('/dashboard');
    $response->assertOk()->assertSee('noindex,nofollow', false);
    expect($response->headers->get('X-Robots-Tag'))->toContain('noindex');
    Sanctum::actingAs($user);
    $this->getJson('/api/v1/seo?path=/blog/seo-post')->assertOk()
        ->assertJsonPath('data.seo.title', 'SEO Post');
});

// ---- Coupons ----
test('coupon engine scopes, first-time, eligible users, currency, limits and expiry', function () {
    $engine = app(CouponEngine::class);
    $user = p10User();
    $shopOnly = p10Coupon(['scopes' => ['shop']]);
    expect($engine->quote($shopOnly->code, 'shop', 100000, $user)['discount_paisa'])->toBe(10000);
    expect(fn () => $engine->quote($shopOnly->code, 'puja', 100000, $user))
        ->toThrow(\App\Modules\Marketing\Exceptions\MarketingException::class);
    $capped = p10Coupon(['percent_bps' => 5000, 'max_discount_paisa' => 5000, 'min_spend_paisa' => 20000]);
    expect($engine->quote($capped->code, 'courses', 100000, $user)['discount_paisa'])->toBe(5000);
    expect(fn () => $engine->quote($capped->code, 'courses', 10000, $user))->toThrow(\App\Modules\Marketing\Exceptions\MarketingException::class);
    $expired = p10Coupon(['expires_at' => now()->subDay()]);
    expect(fn () => $engine->quote($expired->code, 'shop', 100000, $user))->toThrow(\App\Modules\Marketing\Exceptions\MarketingException::class);
    $eligible = p10Coupon(['eligible_user_ids' => [999999]]);
    expect(fn () => $engine->quote($eligible->code, 'shop', 100000, $user))->toThrow(\App\Modules\Marketing\Exceptions\MarketingException::class);
    $currency = p10Coupon(['currency' => 'USD']);
    expect(fn () => $engine->quote($currency->code, 'shop', 100000, $user, 'NPR'))->toThrow(\App\Modules\Marketing\Exceptions\MarketingException::class);
    // First-time: ok before paid activity, blocked after a redemption exists.
    $first = p10Coupon(['first_time_only' => true]);
    expect($engine->quote($first->code, 'shop', 100000, $user)['discount_paisa'])->toBe(10000);
    $engine->redeem($first, $user, 'shop', 'test', 1, 10000, 100000);
    expect(fn () => $engine->quote($first->code, 'shop', 100000, $user))->toThrow(\App\Modules\Marketing\Exceptions\MarketingException::class);
    // Per-user limit.
    $once = p10Coupon(['per_user_limit' => 1]);
    $engine->redeem($once, $user, 'puja', 'test', 2, 1000, 10000);
    expect(fn () => $engine->quote($once->code, 'puja', 100000, $user))->toThrow(\App\Modules\Marketing\Exceptions\MarketingException::class);
    // API quote parity.
    Sanctum::actingAs($user);
    $this->postJson('/api/v1/coupons/quote', ['code' => $shopOnly->code, 'scope' => 'shop', 'gross_paisa' => 50000])
        ->assertOk()->assertJsonPath('data.discount_paisa', 5000);
});

test('coupon integrates into puja booking and course enrollment', function () {
    $this->seed([PujaSeeder::class, CoursesSeeder::class]);
    $customer = p10User('customer', 500000);
    // Puja
    $category = PujaCategory::query()->first();
    $service = PujaService::create([
        'category_id' => $category->id, 'slug' => 'test-puja-'.uniqid(), 'name_en' => 'Test Puja',
        'duration_minutes' => 60, 'base_price_paisa' => 100000, 'currency' => 'NPR',
        'modes' => ['online'], 'is_active' => true,
    ]);
    $pujaCoupon = p10Coupon(['scopes' => ['puja'], 'percent_bps' => 2000]);
    $booking = app(PujaBookingService::class)->create($customer, [
        'service_slug' => $service->slug, 'mode' => 'online',
        'scheduled_at' => now()->addDays(2)->toDateTimeString(), 'coupon_code' => $pujaCoupon->code,
    ]);
    expect($booking->gross_total_paisa)->toBe(100000)
        ->and($booking->discount_paisa)->toBe(20000)
        ->and($booking->total_paisa)->toBe(80000);
    // Cancel unpaid releases coupon usage.
    app(PujaBookingService::class)->cancel($customer, $booking);
    expect($pujaCoupon->fresh()->used_count)->toBe(0);
    // Course
    $instructorUser = p10User('instructor');
    $instructor = CourseInstructor::create(['user_id' => $instructorUser->id, 'status' => 'approved',
        'display_name' => 'Guru', 'slug' => 'guru-'.uniqid()]);
    $courseCategory = CourseCategory::query()->first();
    $course = Course::create(['instructor_id' => $instructor->id, 'category_id' => $courseCategory->id,
        'slug' => 'coupon-course-'.uniqid(), 'title_en' => 'Coupon Course', 'description_en' => 'x',
        'price_paisa' => 100000, 'status' => 'published', 'published_at' => now()]);
    $courseCoupon = p10Coupon(['scopes' => ['courses'], 'percent_bps' => 1000]);
    $enrollment = app(CourseLearningService::class)->enroll($customer, $course, 'p10-enroll-1', $courseCoupon->code);
    expect($enrollment->gross_price_paisa)->toBe(100000)
        ->and($enrollment->discount_paisa)->toBe(10000)
        ->and($enrollment->price_paisa)->toBe(90000)
        ->and($enrollment->discount_source)->toBe('coupon');
});

// ---- Referrals ----
test('referral attribution on registration, self-referral void, reward on first paid, abuse flag', function () {
    $referrer = p10User('customer');
    $code = app(ReferralService::class)->codeFor($referrer)->code;
    // Register via web with referral code.
    $this->post('/register', [
        'name' => 'Referee One', 'email' => 'referee1@example.com',
        'password' => 'password123', 'password_confirmation' => 'password123',
        'terms' => true, 'referral_code' => $code,
    ])->assertRedirect();
    $referee = User::query()->where('email', 'referee1@example.com')->first();
    $referral = Referral::query()->where('referee_id', $referee->id)->first();
    expect($referral)->not->toBeNull()->and($referral->status)->toBe('pending');
    // Qualifying paid event rewards both via promo ledger.
    $wallets = app(WalletService::class);
    $wallets->adjust($wallets->customerWallet($referee), 100000, 'funds', 'p10-ref-fund');
    $plan = MembershipPlan::query()->where('slug', 'premium-monthly')->first();
    app(MembershipService::class)->purchase($referee, $plan, 'p10-ref-membership');
    expect($referral->fresh()->status)->toBe('rewarded');
    expect((int) $wallets->customerWallet($referrer)->fresh()->promo_paisa)->toBe(10000);
    expect((int) $wallets->customerWallet($referee)->fresh()->promo_paisa)->toBeGreaterThanOrEqual(5000);
    // Idempotent: qualifying again does not double-pay.
    app(ReferralService::class)->qualify($referee, 'first_paid', 99900, 'again');
    expect((int) $wallets->customerWallet($referrer)->fresh()->promo_paisa)->toBe(10000);
    // Self-referral recorded void, never rewarded.
    $self = app(ReferralService::class)->attribute($referrer, $code);
    expect($self->status)->toBe('void');
    // Admin void + summary API.
    Sanctum::actingAs($referrer);
    $this->getJson('/api/v1/referrals/mine')->assertOk()->assertJsonPath('data.referral.code', $code);
});

test('same-ip referral is flagged and needs admin approval', function () {
    $referrer = p10User();
    $code = app(ReferralService::class)->codeFor($referrer)->code;
    \Illuminate\Support\Facades\DB::table('user_devices')->insert([
        'user_id' => $referrer->id, 'device_name' => 'test', 'ip_address' => '10.0.0.9',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $referee = p10User();
    $request = \Illuminate\Http\Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => '10.0.0.9']);
    $referral = app(ReferralService::class)->attribute($referee, $code, $request);
    expect($referral->status)->toBe('flagged')->and($referral->flags)->toContain('same_ip');
    // Auto-qualify does not reward flagged.
    app(ReferralService::class)->qualify($referee, 'first_paid', 100000, 'x');
    expect($referral->fresh()->status)->toBe('flagged');
    $admin = p10User('admin');
    $this->actingAs($admin)->postJson('/admin/marketing/referrals/'.$referral->id.'/approve')->assertOk();
    expect($referral->fresh()->status)->toBe('rewarded');
});

// ---- Memberships ----
test('membership lifecycle: purchase ledger, idempotent, cancel keeps benefits, expiry job', function () {
    $user = p10User('customer', 200000);
    $plan = MembershipPlan::query()->where('slug', 'premium-monthly')->first();
    $service = app(MembershipService::class);
    $membership = $service->purchase($user, $plan, 'p10-mem-1');
    expect($membership->status)->toBe('active')->and($membership->price_snapshot_paisa)->toBe(49900);
    $again = $service->purchase($user, $plan, 'p10-mem-1');
    expect($again->id)->toBe($membership->id);
    $wallet = app(WalletService::class)->customerWallet($user)->fresh();
    expect(200000 - (int) $wallet->available_paisa)->toBe(49900);
    // Coupon on membership.
    $coupon = p10Coupon(['scopes' => ['membership'], 'type' => 'fixed', 'value_paisa' => 9900, 'percent_bps' => null]);
    $second = $service->purchase($user, $plan, 'p10-mem-2', $coupon->code);
    expect($second->discount_paisa)->toBe(9900)->and($second->price_snapshot_paisa)->toBe(40000);
    // Cancel current: benefits until end.
    $service->cancel($user, $membership->fresh());
    expect($service->activeMembership($user))->not->toBeNull();
    // Expiry.
    Membership::query()->where('user_id', $user->id)->update(['ends_at' => now()->subDay(), 'starts_at' => now()->subDays(31)]);
    expect($service->expireDue())->toBe(2);
    expect($service->activeMembership($user))->toBeNull();
    expect(NotificationDelivery::query()->where('template_key', 'membership_expired')->exists())->toBeTrue();
    // Insufficient funds blocks.
    $poor = p10User('customer', 100);
    expect(fn () => $service->purchase($poor, $plan, 'p10-mem-poor'))
        ->toThrow(\App\Modules\Finance\Exceptions\InsufficientFundsException::class);
});

test('membership grants AI allowance and course discount benefit', function () {
    $this->seed(CoursesSeeder::class);
    $user = p10User('customer', 500000);
    $plan = MembershipPlan::query()->where('slug', 'premium-monthly')->first();
    app(MembershipService::class)->purchase($user, $plan, 'p10-mem-ai');
    $allowance = app(MembershipService::class)->aiAllowance($user);
    expect($allowance)->not->toBeNull()->and($allowance['daily_remaining'])->toBe(20);
    $usage = app(\App\Modules\Ai\Services\AiChatService::class)->usageState($user);
    expect($usage['membership']['daily_remaining'])->toBe(20);
    // Course discount benefit (10%) without coupon.
    $instructorUser = p10User('instructor');
    $instructor = CourseInstructor::create(['user_id' => $instructorUser->id, 'status' => 'approved',
        'display_name' => 'Guru', 'slug' => 'guru-'.uniqid()]);
    $course = Course::create(['instructor_id' => $instructor->id, 'category_id' => CourseCategory::query()->first()->id,
        'slug' => 'member-course-'.uniqid(), 'title_en' => 'Member Course', 'description_en' => 'x',
        'price_paisa' => 100000, 'status' => 'published', 'published_at' => now()]);
    $enrollment = app(CourseLearningService::class)->enroll($user, $course, 'p10-member-enroll');
    expect($enrollment->discount_paisa)->toBe(10000)->and($enrollment->discount_source)->toBe('membership');
});

// ---- Notifications ----
test('notification delivery logs skipped_unconfigured honestly and honours preferences', function () {
    Notification::fake();
    $user = p10User();
    $user->update(['phone' => '9800000000']);
    $service = app(NotificationDeliveryService::class);
    $deliveries = $service->send($user, 'support_ticket_created', 'support', ['reference' => 'SUP-1'], '/support');
    $byChannel = collect($deliveries)->keyBy('channel');
    expect($byChannel['in_app']->status)->toBe('sent')
        ->and($byChannel['email']->status)->toBe('skipped_unconfigured')
        ->and($byChannel['sms']->status)->toBe('skipped_unconfigured')
        ->and($byChannel['push']->status)->toBe('skipped_unconfigured');
    // Preference off => skipped_preference.
    $service->setPreference($user, 'in_app', 'marketing', false);
    $marketing = $service->sendChannel($user, 'in_app', 'referral_rewarded', 'marketing');
    expect($marketing->status)->toBe('skipped_preference');
    // Marketing requires opt-in by default.
    $user2 = p10User();
    expect($service->preferenceEnabled($user2, 'email', 'marketing'))->toBeFalse();
    // Prefs API parity.
    Sanctum::actingAs($user);
    $this->putJson('/api/v1/notifications/preferences', ['preferences' => [
        ['channel' => 'email', 'category' => 'support', 'enabled' => false],
    ]])->assertOk();
    expect($service->preferenceEnabled($user, 'email', 'support'))->toBeFalse();
});

// ---- Support ----
test('support authorization: internal notes hidden from customer, other users 404, rating', function () {
    $customer = p10User();
    $other = p10User();
    $agent = p10User('support_agent');
    $this->actingAs($customer)->postJson('/support', [
        'subject' => 'Billing question', 'message' => 'Why charged?',
    ])->assertCreated();
    $ticket = SupportTicket::query()->first();
    $this->actingAs($agent)->postJson('/admin/support/'.$ticket->uuid.'/reply', [
        'message' => 'Internal investigation note', 'is_internal' => true,
    ])->assertOk();
    $this->actingAs($agent)->postJson('/admin/support/'.$ticket->uuid.'/reply', [
        'message' => 'We are checking your billing.',
    ])->assertOk();
    // Customer view hides internal note.
    $this->actingAs($customer)->get('/support/'.$ticket->uuid)->assertOk()
        ->assertSee('We are checking your billing.', false)
        ->assertDontSee('Internal investigation note', false);
    Sanctum::actingAs($customer);
    $this->getJson('/api/v1/support/tickets/'.$ticket->uuid)->assertOk()
        ->assertDontSee('Internal investigation note', false);
    // Other customer cannot see ticket.
    $this->actingAs($other)->get('/support/'.$ticket->uuid)->assertNotFound();
    // Customer cannot post internal note / access admin.
    $this->actingAs($customer)->get('/admin/support')->assertForbidden();
    // Resolve + rate.
    $this->actingAs($agent)->putJson('/admin/support/'.$ticket->uuid, ['status' => 'resolved', 'assigned_to' => $agent->id])->assertOk();
    expect($ticket->fresh()->first_response_at)->not->toBeNull();
    $this->actingAs($customer)->postJson('/support/'.$ticket->uuid.'/rate', ['rating' => 5])->assertOk();
    expect($ticket->fresh()->satisfaction_rating)->toBe(5);
});

// ---- Analytics + permissions + API ----
test('admin analytics returns real aggregates and requires permission', function () {
    $admin = p10User('admin');
    $customer = p10User();
    $this->actingAs($customer)->get('/admin/analytics')->assertForbidden();
    $this->actingAs($admin)->get('/admin/analytics')->assertOk();
    Sanctum::actingAs($admin);
    $this->getJson('/api/v1/admin/analytics')->assertOk()
        ->assertJsonStructure(['data' => ['analytics' => ['registrations', 'revenue_by_module_paisa', 'retention_cohorts', 'membership']]]);
});

test('phase10 permissions seeded and content manager cannot publish blog via API', function () {
    $content = p10User('content_manager');
    expect($content->hasPermission('blog.create'))->toBeTrue()
        ->and($content->hasPermission('blog.publish'))->toBeFalse()
        ->and($content->hasPermission('cms.publish'))->toBeFalse();
    $support = p10User('support_agent');
    expect($support->hasPermission('support.tickets.manage'))->toBeTrue();
    // Public API parity.
    $this->getJson('/api/v1/cms/pages')->assertOk()->assertJsonPath('data.pages.0.slug', 'about');
    $this->getJson('/api/v1/blog')->assertOk()->assertJsonPath('data.posts', []);
    $this->getJson('/api/v1/membership/plans')->assertOk();
    $this->getJson('/api/v1/homepage')->assertOk()->assertJsonPath('data.hero_banners', []);
});

test('seeders idempotent: phase10 reseed keeps counts', function () {
    $this->seed(Phase10Seeder::class);
    $this->seed(Phase10Seeder::class);
    expect(CmsPage::count())->toBe(7)
        ->and(MembershipPlan::count())->toBe(3)
        ->and(BlogPost::count())->toBe(0);
});
