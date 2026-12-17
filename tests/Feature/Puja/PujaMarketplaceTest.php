<?php

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Finance\Models\AstrologerEarning;
use App\Modules\Finance\Models\JournalEntry;
use App\Modules\Finance\Services\LedgerService;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Puja\Jobs\PujaAutoConfirmJob;
use App\Modules\Puja\Models\PujaBooking;
use App\Modules\Puja\Models\PujaCategory;
use App\Modules\Puja\Models\PujaProvider;
use App\Modules\Puja\Models\PujaService;
use App\Modules\Puja\Notifications\PujaNotification;
use App\Modules\Puja\Services\PujaBookingService;
use App\Modules\Settings\Services\SettingsService;
use Database\Seeders\FinanceSeeder;
use Database\Seeders\PujaSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed([FinanceSeeder::class, PujaSeeder::class]);
});

function pujaTestUser(string $role = 'customer', int $fundPaisa = 0): User
{
    $user = User::factory()->create();
    $user->assignRole($role);
    if ($fundPaisa > 0) {
        $wallets = app(WalletService::class);
        $wallets->adjust($wallets->customerWallet($user), $fundPaisa, 'test funds', 'puja-fund-'.$user->id.'-'.uniqid());
    }

    return $user;
}

function pujaTestService(array $overrides = []): PujaService
{
    $category = PujaCategory::query()->firstOrCreate(['slug' => 'test-cat'], ['name_en' => 'Test Cat', 'is_active' => true]);

    return PujaService::create(array_merge([
        'category_id' => $category->id, 'slug' => 'test-puja-'.uniqid(),
        'name_en' => 'Test Puja', 'name_ne' => 'परीक्षण पूजा', 'name_hi' => 'परीक्षण पूजा',
        'description_en' => 'A test ritual', 'duration_minutes' => 60,
        'base_price_paisa' => 100000, 'currency' => 'NPR', 'modes' => ['online', 'offline'],
        'is_active' => true,
    ], $overrides));
}

function pujaTestProvider(array $overrides = []): PujaProvider
{
    $user = pujaTestUser('puja_provider');

    return PujaProvider::create(array_merge([
        'user_id' => $user->id, 'status' => 'approved', 'display_name' => 'Pandit Test',
        'languages' => ['ne', 'en'], 'service_areas' => ['Kathmandu'], 'modes' => ['online', 'offline'],
        'timezone' => 'Asia/Kathmandu', 'is_available' => true,
        'payout_method' => 'bank', 'payout_details' => '1234567890',
        'terms_accepted_at' => now(), 'terms_version' => '1.0',
    ], $overrides));
}

function pujaTestBooking($test, User $customer, PujaService $service, array $overrides = []): array
{
    $response = $test->actingAs($customer)->postJson('/e-puja/bookings', array_merge([
        'service_slug' => $service->slug, 'mode' => 'online',
        'scheduled_at' => now()->addDays(5)->format('Y-m-d H:i:s'),
        'timezone' => 'Asia/Kathmandu',
        'family_details' => ['names' => ['Asha'], 'gotra' => 'Kashyap'],
        'sankalp_details' => ['purpose' => 'Peace', 'names' => ['Asha']],
    ], $overrides))->assertCreated();

    return $response->json('data.booking');
}

function pujaTestPaidBooking($test, User $customer, PujaService $service, array $overrides = []): PujaBooking
{
    $booking = pujaTestBooking($test, $customer, $service, $overrides);
    $test->actingAs($customer)->postJson("/e-puja/bookings/{$booking['uuid']}/pay")->assertOk();

    return PujaBooking::query()->where('uuid', $booking['uuid'])->firstOrFail();
}

test('public catalog lists only active services and supports search/filter/detail', function () {
    $active = pujaTestService(['name_en' => 'Satyanarayan Puja']);
    pujaTestService(['name_en' => 'Hidden Puja', 'is_active' => false]);

    $this->get('/e-puja')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Puja/Index')
        ->has('services', 1)
        ->where('services.0.slug', $active->slug));
    $this->get('/e-puja?search=Satya')->assertOk()
        ->assertInertia(fn ($page) => $page->has('services', 1));
    $this->get('/e-puja?search=nomatch')->assertOk()
        ->assertInertia(fn ($page) => $page->has('services', 0));
    $this->get("/e-puja/{$active->slug}")->assertOk()
        ->assertInertia(fn ($page) => $page->component('Puja/Show')->where('service.slug', $active->slug));
    $this->getJson("/api/v1/puja/services/{$active->slug}")->assertOk()
        ->assertJsonPath('data.service.slug', $active->slug);
    $this->getJson('/api/v1/puja/services')->assertOk()->assertJsonCount(1, 'data.services');
});

test('no priced services are seeded; only admin-editable categories', function () {
    expect(PujaService::count())->toBe(0)
        ->and(PujaCategory::count())->toBeGreaterThan(0);
    $this->seed(PujaSeeder::class); // idempotent re-seed
    expect(PujaCategory::count())->toBe(6);
});

test('admin catalog CRUD is permission-guarded and audit-logged', function () {
    $admin = pujaTestUser('admin');
    $customer = pujaTestUser();
    $category = PujaCategory::firstOrFail();

    $this->actingAs($customer)->postJson('/admin/puja/services', [
        'category_id' => $category->id, 'name_en' => 'Nope', 'duration_minutes' => 60, 'base_price_paisa' => 1000,
    ])->assertForbidden();

    $id = $this->actingAs($admin)->postJson('/admin/puja/services', [
        'category_id' => $category->id, 'name_en' => 'Admin Puja', 'duration_minutes' => 90,
        'base_price_paisa' => 50000, 'modes' => ['online'],
    ])->assertCreated()->json('data.service.id');

    $packageId = $this->actingAs($admin)->postJson("/admin/puja/services/{$id}/packages", [
        'name_en' => 'Deluxe', 'price_paisa' => 80000,
    ])->assertCreated()->json('data.package.id');
    $this->actingAs($admin)->postJson("/admin/puja/services/{$id}/addons", [
        'name_en' => 'Extra diya', 'price_paisa' => 5000,
    ])->assertCreated();
    $this->actingAs($admin)->putJson("/admin/puja/packages/{$packageId}", [
        'name_en' => 'Deluxe Plus', 'price_paisa' => 90000,
    ])->assertOk()->assertJsonPath('data.package.price_paisa', 90000);

    expect(AuditLog::query()->where('action', 'puja.service_saved')->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'puja.package_saved')->exists())->toBeTrue();
});

test('booking snapshots price/package/addons/policy and ignores client amounts', function () {
    $customer = pujaTestUser('customer', 500000);
    $service = pujaTestService();
    $package = $service->packages()->create(['slug' => 'deluxe', 'name_en' => 'Deluxe', 'price_paisa' => 150000, 'is_active' => true]);
    $addon = $service->addons()->create(['name_en' => 'Flowers', 'price_paisa' => 10000, 'is_active' => true]);

    $booking = pujaTestBooking($this, $customer, $service, [
        'package_id' => $package->id,
        'addons' => [['id' => $addon->id, 'quantity' => 2]],
        'total_paisa' => 1, // client-supplied amount must be ignored
    ]);

    expect($booking['total_paisa'])->toBe(170000)
        ->and($booking['status'])->toBe('PENDING_PAYMENT')
        ->and($booking['policy_snapshot']['full_refund_hours'])->toBe(72)
        ->and($booking['service_snapshot']['package']['price_paisa'])->toBe(150000);

    // Later price changes never rewrite the booking snapshot.
    $service->update(['base_price_paisa' => 999999]);
    $package->update(['price_paisa' => 888888]);
    $fresh = PujaBooking::findOrFail($booking['id']);
    expect($fresh->total_paisa)->toBe(170000)
        ->and($fresh->service_snapshot['package']['price_paisa'])->toBe(150000);
});

test('duplicate booking idempotency key returns the same booking', function () {
    $customer = pujaTestUser('customer', 500000);
    $service = pujaTestService();
    $first = pujaTestBooking($this, $customer, $service, ['idempotency_key' => 'dup-key-1']);
    $second = pujaTestBooking($this, $customer, $service, ['idempotency_key' => 'dup-key-1']);
    expect($second['id'])->toBe($first['id'])
        ->and(PujaBooking::count())->toBe(1);
});

test('pay holds wallet funds, snapshots commission, and duplicate pay charges once', function () {
    $customer = pujaTestUser('customer', 500000);
    $service = pujaTestService(); // 100000 paisa, global commission 20%
    $booking = pujaTestBooking($this, $customer, $service);

    $this->actingAs($customer)->postJson("/e-puja/bookings/{$booking['uuid']}/pay")
        ->assertOk()->assertJsonPath('data.booking.status', 'AWAITING_ASSIGNMENT')
        ->assertJsonPath('data.booking.payment_status', 'held');
    $this->actingAs($customer)->postJson("/e-puja/bookings/{$booking['uuid']}/pay")->assertOk();

    $wallet = app(WalletService::class)->customerWallet($customer)->refresh();
    expect($wallet->available_paisa)->toBe(400000)
        ->and($wallet->reserved_paisa)->toBe(100000);

    $fresh = PujaBooking::findOrFail($booking['id']);
    expect($fresh->commission_snapshot['commission_paisa'])->toBe(20000)
        ->and($fresh->commission_snapshot['net_paisa'])->toBe(80000)
        ->and($fresh->events()->pluck('to_status')->all())
        ->toContain('CONFIRMED', 'AWAITING_ASSIGNMENT');
    expect(JournalEntry::query()->where('idempotency_key', 'like', 'hold:puja:pay:%')->count())->toBe(1);
});

test('insufficient wallet balance blocks payment and leaves booking pending', function () {
    $customer = pujaTestUser('customer', 1000);
    $service = pujaTestService();
    $booking = pujaTestBooking($this, $customer, $service);

    $this->actingAs($customer)->postJson("/e-puja/bookings/{$booking['uuid']}/pay")
        ->assertStatus(422)->assertJsonPath('error.code', 'insufficient_funds');

    $fresh = PujaBooking::findOrFail($booking['id']);
    expect($fresh->status)->toBe('PENDING_PAYMENT')
        ->and($fresh->wallet_hold_id)->toBeNull()
        ->and(app(WalletService::class)->customerWallet($customer)->refresh()->available_paisa)->toBe(1000);
});

test('full lifecycle: assign, accept, start, evidence, complete, confirm captures split', function () {
    Notification::fake();
    $admin = pujaTestUser('admin');
    $customer = pujaTestUser('customer', 500000);
    $provider = pujaTestProvider();
    $service = pujaTestService();
    $booking = pujaTestPaidBooking($this, $customer, $service);

    $this->actingAs($admin)->postJson("/admin/puja/bookings/{$booking->uuid}/assign", ['provider_id' => $provider->id])
        ->assertOk()->assertJsonPath('data.booking.status', 'ASSIGNED');
    $this->actingAs($provider->user)->postJson("/e-puja/provider/bookings/{$booking->uuid}/accept")
        ->assertOk()->assertJsonPath('data.booking.status', 'SCHEDULED');

    // Too early to start.
    $this->actingAs($provider->user)->postJson("/e-puja/provider/bookings/{$booking->uuid}/start")
        ->assertStatus(422)->assertJsonPath('error.code', 'puja_too_early_to_start');

    $this->travelTo($booking->scheduled_start_at->copy()->subMinutes(30));
    $this->actingAs($provider->user)->postJson("/e-puja/provider/bookings/{$booking->uuid}/start")
        ->assertOk()->assertJsonPath('data.booking.status', 'IN_PROGRESS');

    // Evidence required before completion.
    $this->actingAs($provider->user)->postJson("/e-puja/provider/bookings/{$booking->uuid}/complete")
        ->assertStatus(422)->assertJsonPath('error.code', 'puja_evidence_required');
    $this->actingAs($provider->user)->postJson("/e-puja/provider/bookings/{$booking->uuid}/evidence", [
        'type' => 'video_link', 'url' => 'https://example.com/puja-video', 'note' => 'Recording',
    ])->assertCreated();
    $this->actingAs($provider->user)->postJson("/e-puja/provider/bookings/{$booking->uuid}/complete")
        ->assertOk()->assertJsonPath('data.booking.status', 'COMPLETED');

    $this->actingAs($customer)->postJson("/e-puja/bookings/{$booking->uuid}/confirm")
        ->assertOk()->assertJsonPath('data.booking.payment_status', 'captured');

    $wallets = app(WalletService::class);
    expect($wallets->customerWallet($customer)->refresh()->reserved_paisa)->toBe(0)
        ->and($wallets->earningsWallet($provider->user)->refresh()->pending_paisa)->toBe(80000);

    $earning = AstrologerEarning::query()->where('service', 'e_puja')->firstOrFail();
    expect($earning->gross_paisa)->toBe(100000)
        ->and($earning->commission_paisa)->toBe(20000)
        ->and($earning->net_paisa)->toBe(80000);
    $journal = JournalEntry::findOrFail($earning->journal_entry_id);
    expect($journal->lines->sum('debit_paisa'))->toBe($journal->lines->sum('credit_paisa'));

    // Ledger reconciliation: cached buckets match journal derivation.
    foreach ([$wallets->customerWallet($customer), $wallets->earningsWallet($provider->user)] as $wallet) {
        expect(app(LedgerService::class)->reconcileWallet($wallet->refresh())['ok'])->toBeTrue();
    }
    Notification::assertSentTo($customer, PujaNotification::class);
});

test('provider double-booking conflict is prevented transactionally', function () {
    $admin = pujaTestUser('admin');
    $customer = pujaTestUser('customer', 1000000);
    $provider = pujaTestProvider();
    $service = pujaTestService();
    $start = now()->addDays(5)->format('Y-m-d H:i:s');

    $first = pujaTestPaidBooking($this, $customer, $service, ['scheduled_at' => $start]);
    $second = pujaTestPaidBooking($this, $customer, $service, ['scheduled_at' => $start]);

    $this->actingAs($admin)->postJson("/admin/puja/bookings/{$first->uuid}/assign", ['provider_id' => $provider->id])->assertOk();
    $this->actingAs($admin)->postJson("/admin/puja/bookings/{$second->uuid}/assign", ['provider_id' => $provider->id])
        ->assertStatus(422)->assertJsonPath('error.code', 'puja_provider_conflict');
    expect($second->refresh()->provider_id)->toBeNull();
});

test('provider reassignment moves the booking and records assignment history', function () {
    $admin = pujaTestUser('admin');
    $customer = pujaTestUser('customer', 500000);
    $one = pujaTestProvider();
    $two = pujaTestProvider();
    $booking = pujaTestPaidBooking($this, $customer, pujaTestService());

    $this->actingAs($admin)->postJson("/admin/puja/bookings/{$booking->uuid}/assign", ['provider_id' => $one->id])->assertOk();
    $this->actingAs($admin)->postJson("/admin/puja/bookings/{$booking->uuid}/assign", ['provider_id' => $two->id, 'reason' => 'provider unavailable'])
        ->assertOk()->assertJsonPath('data.booking.provider.provider_id', $two->id);

    $booking->refresh();
    expect($booking->assignments()->count())->toBe(2)
        ->and($booking->assignments()->whereNull('unassigned_at')->first()->provider_id)->toBe($two->id)
        ->and(AuditLog::query()->where('action', 'puja.booking_assigned')->count())->toBe(2);
});

test('auto-assign picks an eligible approved provider and skips unavailable ones', function () {
    app(SettingsService::class)->set('puja.auto_assign', true);
    $customer = pujaTestUser('customer', 500000);
    pujaTestProvider(['is_available' => false]);
    $eligible = pujaTestProvider();

    $booking = pujaTestPaidBooking($this, $customer, pujaTestService());
    expect($booking->status)->toBe('ASSIGNED')
        ->and($booking->provider_id)->toBe($eligible->id);
});

test('cancellation tiers: full, partial and no refund with exact ledger balances', function () {
    $customer = pujaTestUser('customer', 1000000);
    $provider = pujaTestProvider();
    $admin = pujaTestUser('admin');
    $service = pujaTestService(); // 100000

    // Full refund: start in 5 days (>= 72h).
    $full = pujaTestPaidBooking($this, $customer, $service);
    $this->actingAs($customer)->postJson("/e-puja/bookings/{$full->uuid}/cancel")->assertOk();
    expect($full->refresh()->refund_paisa)->toBe(100000)
        ->and($full->cancellation_fee_paisa)->toBe(0)
        ->and($full->status)->toBe('CANCELLED');

    // Partial 50%: start in 48h, provider assigned (fee split 80/20).
    $partial = pujaTestPaidBooking($this, $customer, $service, [
        'scheduled_at' => now()->addHours(48)->format('Y-m-d H:i:s'),
    ]);
    $this->actingAs($admin)->postJson("/admin/puja/bookings/{$partial->uuid}/assign", ['provider_id' => $provider->id])->assertOk();
    $this->actingAs($customer)->postJson("/e-puja/bookings/{$partial->uuid}/cancel")->assertOk();
    expect($partial->refresh()->refund_paisa)->toBe(50000)
        ->and($partial->cancellation_fee_paisa)->toBe(50000);
    expect(app(WalletService::class)->earningsWallet($provider->user)->refresh()->pending_paisa)->toBe(40000);

    // No refund: start in 13h, travel 2h forward -> 11h to start (< 24h).
    $none = pujaTestPaidBooking($this, $customer, $service, [
        'scheduled_at' => now()->addHours(13)->format('Y-m-d H:i:s'),
    ]);
    $this->travel(2)->hours();
    $this->actingAs($customer)->postJson("/e-puja/bookings/{$none->uuid}/cancel")->assertOk();
    expect($none->refresh()->refund_paisa)->toBe(0)
        ->and($none->cancellation_fee_paisa)->toBe(100000);

    $wallet = app(WalletService::class)->customerWallet($customer)->refresh();
    // 1000000 - 0 (full refund) - 50000 net partial - 100000 none = 850000 available, 0 reserved.
    expect($wallet->available_paisa)->toBe(850000)
        ->and($wallet->reserved_paisa)->toBe(0);
    expect(app(LedgerService::class)->reconcileWallet($wallet)['ok'])->toBeTrue();
});

test('admin cancel always refunds in full', function () {
    $admin = pujaTestUser('admin');
    $customer = pujaTestUser('customer', 500000);
    $booking = pujaTestPaidBooking($this, $customer, pujaTestService(), [
        'scheduled_at' => now()->addHours(13)->format('Y-m-d H:i:s'),
    ]);
    $this->actingAs($admin)->postJson("/admin/puja/bookings/{$booking->uuid}/cancel", ['reason' => 'ops'])
        ->assertOk();
    expect($booking->refresh()->refund_paisa)->toBe(100000);
});

test('dispute resolution refunds from the hold; release captures to provider', function () {
    $admin = pujaTestUser('admin');
    $customer = pujaTestUser('customer', 1000000);
    $provider = pujaTestProvider();
    $service = pujaTestService();

    $booking = pujaTestPaidBooking($this, $customer, $service);
    $this->actingAs($admin)->postJson("/admin/puja/bookings/{$booking->uuid}/assign", ['provider_id' => $provider->id])->assertOk();
    $this->actingAs($customer)->postJson("/e-puja/bookings/{$booking->uuid}/dispute", ['reason' => 'Provider did not show'])
        ->assertOk()->assertJsonPath('data.booking.status', 'DISPUTED');
    $this->actingAs($admin)->postJson("/admin/puja/bookings/{$booking->uuid}/resolve-dispute", [
        'resolution' => 'refund_partial', 'refund_paisa' => 60000,
    ])->assertOk()->assertJsonPath('data.booking.status', 'REFUNDED');
    expect($booking->refresh()->refund_paisa)->toBe(60000);
    // Captured 40000 -> provider net 32000.
    expect(app(WalletService::class)->earningsWallet($provider->user)->refresh()->pending_paisa)->toBe(32000);
});

test('post-capture admin refund claws back provider earnings and commission', function () {
    $admin = pujaTestUser('admin');
    $customer = pujaTestUser('customer', 500000);
    $provider = pujaTestProvider();
    $booking = pujaTestPaidBooking($this, $customer, pujaTestService());
    $this->actingAs($admin)->postJson("/admin/puja/bookings/{$booking->uuid}/assign", ['provider_id' => $provider->id])->assertOk();
    $this->actingAs($provider->user)->postJson("/e-puja/provider/bookings/{$booking->uuid}/accept")->assertOk();
    $this->travelTo($booking->scheduled_start_at->copy()->subMinutes(10));
    $this->actingAs($provider->user)->postJson("/e-puja/provider/bookings/{$booking->uuid}/start")->assertOk();
    $this->actingAs($provider->user)->postJson("/e-puja/provider/bookings/{$booking->uuid}/complete", ['note' => 'Done with photo shared'])->assertOk();
    $this->actingAs($customer)->postJson("/e-puja/bookings/{$booking->uuid}/confirm")->assertOk();
    expect(app(WalletService::class)->earningsWallet($provider->user)->refresh()->pending_paisa)->toBe(80000);

    $this->actingAs($admin)->postJson("/admin/puja/bookings/{$booking->uuid}/refund", [
        'amount_paisa' => 100000, 'reason' => 'service failure',
    ])->assertOk()->assertJsonPath('data.booking.status', 'REFUNDED');

    $wallets = app(WalletService::class);
    expect($wallets->earningsWallet($provider->user)->refresh()->pending_paisa)->toBe(0)
        ->and($wallets->customerWallet($customer)->refresh()->available_paisa)->toBe(500000);
    expect(app(LedgerService::class)->reconcileWallet($wallets->customerWallet($customer)->refresh())['ok'])->toBeTrue();
});

test('unauthorized status changes and IDOR are blocked', function () {
    $customer = pujaTestUser('customer', 500000);
    $other = pujaTestUser('customer', 500000);
    $provider = pujaTestProvider();
    $booking = pujaTestPaidBooking($this, $customer, pujaTestService());

    // Other customer cannot view/pay/cancel/confirm/dispute.
    $this->actingAs($other)->getJson("/e-puja/bookings/{$booking->uuid}")->assertNotFound();
    $this->actingAs($other)->postJson("/e-puja/bookings/{$booking->uuid}/cancel")->assertNotFound();
    $this->actingAs($other)->postJson("/e-puja/bookings/{$booking->uuid}/confirm")->assertNotFound();
    Sanctum::actingAs($other);
    $this->getJson("/api/v1/puja/bookings/{$booking->uuid}")->assertNotFound();

    // Customer cannot run provider/admin actions.
    $this->actingAs($customer)->postJson("/e-puja/provider/bookings/{$booking->uuid}/accept")->assertForbidden();
    $this->actingAs($customer)->postJson("/admin/puja/bookings/{$booking->uuid}/assign", ['provider_id' => $provider->id])->assertForbidden();
    $this->actingAs($customer)->postJson("/admin/puja/bookings/{$booking->uuid}/refund", ['amount_paisa' => 1])->assertForbidden();

    // Invalid transition: confirm before completion.
    $this->actingAs($customer)->postJson("/e-puja/bookings/{$booking->uuid}/confirm")
        ->assertStatus(422)->assertJsonPath('error.code', 'puja_invalid_transition');
    expect($booking->refresh()->status)->toBe('AWAITING_ASSIGNMENT');
});

test('timezone handling converts booking time to app timezone for scheduling', function () {
    $customer = pujaTestUser('customer', 500000);
    $service = pujaTestService();
    // 10:00 in Asia/Kathmandu (UTC+5:45) == 04:15 UTC; stored in app tz (Kathmandu).
    $date = now()->addDays(5)->format('Y-m-d');
    $booking = pujaTestBooking($this, $customer, $service, [
        'scheduled_at' => $date.' 10:00:00', 'timezone' => 'Asia/Kathmandu',
    ]);
    expect(PujaBooking::findOrFail($booking['id'])->scheduled_start_at->format('H:i'))->toBe('10:00');

    // Same wall time in UTC is 15:45 Kathmandu.
    $booking2 = pujaTestBooking($this, $customer, $service, [
        'scheduled_at' => $date.' 10:00:00', 'timezone' => 'UTC',
    ]);
    expect(PujaBooking::findOrFail($booking2['id'])->scheduled_start_at->format('H:i'))->toBe('15:45')
        ->and($booking2['timezone'])->toBe('UTC');
});

test('provider onboarding lifecycle with KYC, encrypted payout and role only on approval', function () {
    Storage::fake('local');
    $admin = pujaTestUser('admin');
    $applicant = pujaTestUser();

    $this->actingAs($applicant)->putJson('/e-puja/provider/apply', [
        'display_name' => 'Pandit Applicant', 'languages' => ['ne'], 'service_areas' => ['Pokhara'],
        'modes' => ['offline'], 'payout_method' => 'esewa', 'payout_details' => '9841000000',
        'terms_accepted' => true,
    ])->assertOk()->assertJsonPath('data.provider.status', 'draft')
        ->assertJsonPath('data.provider.payout_details_masked', '******0000');
    expect($applicant->fresh()->hasRole('puja_provider'))->toBeFalse();

    // Cannot submit without identity document.
    $this->actingAs($applicant)->postJson('/e-puja/provider/apply/submit')
        ->assertStatus(422)->assertJsonPath('error.code', 'puja_application_incomplete');

    $this->actingAs($applicant)->postJson('/e-puja/provider/apply/documents', [
        'type' => 'identity',
        'document' => UploadedFile::fake()->image('citizenship.jpg'),
    ])->assertCreated();
    $provider = PujaProvider::where('user_id', $applicant->id)->firstOrFail();
    $document = $provider->documents()->firstOrFail();
    Storage::disk('local')->assertExists($document->path);
    // Raw payout value is encrypted at rest.
    expect(DB::table('puja_providers')->where('id', $provider->id)->value('payout_details'))
        ->not->toContain('9841000000');

    $this->actingAs($applicant)->postJson('/e-puja/provider/apply/submit')
        ->assertOk()->assertJsonPath('data.provider.status', 'submitted');
    // Locked while submitted.
    $this->actingAs($applicant)->putJson('/e-puja/provider/apply', ['display_name' => 'Changed'])
        ->assertStatus(422)->assertJsonPath('error.code', 'puja_application_locked');

    $this->actingAs($admin)->postJson("/admin/puja/providers/{$provider->id}/review", ['action' => 'start_review'])
        ->assertOk()->assertJsonPath('data.provider.status', 'under_review');
    $this->actingAs($admin)->postJson("/admin/puja/providers/{$provider->id}/review", [
        'action' => 'needs_correction', 'reason' => 'Blurry document',
    ])->assertOk()->assertJsonPath('data.provider.status', 'needs_correction');
    $this->actingAs($applicant)->postJson('/e-puja/provider/apply/submit')->assertOk();
    $this->actingAs($admin)->postJson("/admin/puja/providers/{$provider->id}/review", ['action' => 'approve'])
        ->assertOk()->assertJsonPath('data.provider.status', 'approved');
    expect($applicant->fresh()->hasRole('puja_provider'))->toBeTrue()
        ->and($applicant->fresh()->hasPermission('puja.provider.operate'))->toBeTrue();
    expect(AuditLog::query()->where('action', 'puja.provider_approve')->exists())->toBeTrue();

    // Suspend removes the role; reactivate restores it.
    $this->actingAs($admin)->postJson("/admin/puja/providers/{$provider->id}/review", [
        'action' => 'suspend', 'reason' => 'complaint',
    ])->assertOk()->assertJsonPath('data.provider.status', 'suspended');
    expect($applicant->fresh()->hasRole('puja_provider'))->toBeFalse();
    $this->actingAs($admin)->postJson("/admin/puja/providers/{$provider->id}/review", ['action' => 'reactivate'])->assertOk();
    expect($applicant->fresh()->hasRole('puja_provider'))->toBeTrue();

    // KYC download: stranger forbidden, admin allowed + audited.
    $stranger = pujaTestUser();
    $this->actingAs($stranger)->get("/e-puja/provider/apply/documents/{$document->id}/download")->assertForbidden();
    $this->actingAs($admin)->get("/e-puja/provider/apply/documents/{$document->id}/download")->assertOk();
    expect(AuditLog::query()->where('action', 'puja.kyc_document_viewed')->exists())->toBeTrue();
});

test('rejected provider can edit and reapply; invalid review transitions rejected', function () {
    Storage::fake('local');
    $admin = pujaTestUser('admin');
    $applicant = pujaTestUser();
    $this->actingAs($applicant)->putJson('/e-puja/provider/apply', [
        'display_name' => 'P', 'languages' => ['ne'], 'service_areas' => ['Kathmandu'],
        'payout_method' => 'bank', 'payout_details' => '111222', 'terms_accepted' => true,
    ])->assertOk();
    $this->actingAs($applicant)->postJson('/e-puja/provider/apply/documents', [
        'type' => 'identity', 'document' => UploadedFile::fake()->create('id.pdf', 10, 'application/pdf'),
    ])->assertCreated();
    $provider = PujaProvider::where('user_id', $applicant->id)->firstOrFail();

    // Approve from draft is invalid.
    $this->actingAs($admin)->postJson("/admin/puja/providers/{$provider->id}/review", ['action' => 'approve'])
        ->assertStatus(422)->assertJsonPath('error.code', 'puja_invalid_transition');

    $this->actingAs($applicant)->postJson('/e-puja/provider/apply/submit')->assertOk();
    $this->actingAs($admin)->postJson("/admin/puja/providers/{$provider->id}/review", [
        'action' => 'reject', 'reason' => 'insufficient experience',
    ])->assertOk()->assertJsonPath('data.provider.status', 'rejected');
    $this->actingAs($applicant)->putJson('/e-puja/provider/apply', ['bio' => '10 years experience'])
        ->assertOk()->assertJsonPath('data.provider.status', 'draft');
});

test('provider decline returns booking to awaiting assignment', function () {
    $admin = pujaTestUser('admin');
    $customer = pujaTestUser('customer', 500000);
    $provider = pujaTestProvider();
    $booking = pujaTestPaidBooking($this, $customer, pujaTestService());
    $this->actingAs($admin)->postJson("/admin/puja/bookings/{$booking->uuid}/assign", ['provider_id' => $provider->id])->assertOk();
    $this->actingAs($provider->user)->postJson("/e-puja/provider/bookings/{$booking->uuid}/decline", ['reason' => 'travel'])
        ->assertOk()->assertJsonPath('data.booking.status', 'AWAITING_ASSIGNMENT');
    expect($booking->refresh()->provider_id)->toBeNull();
});

test('API v1 parity: catalog, booking, pay, provider application, admin reports', function () {
    $admin = pujaTestUser('admin');
    $customer = pujaTestUser('customer', 500000);
    $service = pujaTestService();

    Sanctum::actingAs($customer);
    $uuid = $this->postJson('/api/v1/puja/bookings', [
        'service_slug' => $service->slug, 'mode' => 'online',
        'scheduled_at' => now()->addDays(5)->format('Y-m-d H:i:s'), 'timezone' => 'Asia/Kathmandu',
    ])->assertCreated()->assertJsonPath('success', true)->json('data.booking.uuid');
    $this->postJson("/api/v1/puja/bookings/{$uuid}/pay")->assertOk()
        ->assertJsonPath('data.booking.status', 'AWAITING_ASSIGNMENT');
    $this->getJson('/api/v1/puja/bookings')->assertOk()->assertJsonCount(1, 'data.bookings');
    $this->getJson('/api/v1/puja/provider/application')->assertOk()
        ->assertJsonPath('data.provider.status', 'draft');

    Sanctum::actingAs($admin);
    $this->getJson('/api/v1/admin/puja/reports')->assertOk()
        ->assertJsonPath('data.reports.bookings_total', 1);
    $this->getJson('/api/v1/admin/puja/bookings')->assertOk()->assertJsonCount(1, 'data.bookings');
    $this->getJson('/api/v1/admin/puja/catalog')->assertOk();

    // Customer cannot reach admin API.
    Sanctum::actingAs($customer);
    $this->getJson('/api/v1/admin/puja/reports')->assertForbidden();
});

test('offline booking requires address and region availability is enforced', function () {
    $customer = pujaTestUser('customer', 500000);
    $service = pujaTestService(['regions' => ['Kathmandu']]);
    $this->actingAs($customer)->postJson('/e-puja/bookings', [
        'service_slug' => $service->slug, 'mode' => 'offline',
        'scheduled_at' => now()->addDays(5)->format('Y-m-d H:i:s'),
    ])->assertStatus(422)->assertJsonPath('error.code', 'puja_location_required');
    $this->actingAs($customer)->postJson('/e-puja/bookings', [
        'service_slug' => $service->slug, 'mode' => 'offline',
        'scheduled_at' => now()->addDays(5)->format('Y-m-d H:i:s'),
        'location_address' => 'Somewhere', 'location_city' => 'Pokhara', 'region' => 'Pokhara',
    ])->assertStatus(422)->assertJsonPath('error.code', 'puja_region_unavailable');
});

test('auto-confirm job captures after dispute window', function () {
    $admin = pujaTestUser('admin');
    $customer = pujaTestUser('customer', 500000);
    $provider = pujaTestProvider();
    $booking = pujaTestPaidBooking($this, $customer, pujaTestService());
    $this->actingAs($admin)->postJson("/admin/puja/bookings/{$booking->uuid}/assign", ['provider_id' => $provider->id])->assertOk();
    $this->actingAs($provider->user)->postJson("/e-puja/provider/bookings/{$booking->uuid}/accept")->assertOk();
    $this->travelTo($booking->scheduled_start_at->copy()->subMinutes(5));
    $this->actingAs($provider->user)->postJson("/e-puja/provider/bookings/{$booking->uuid}/start")->assertOk();
    $this->actingAs($provider->user)->postJson("/e-puja/provider/bookings/{$booking->uuid}/complete", ['note' => 'done'])->assertOk();

    // Not yet due.
    expect(app(PujaAutoConfirmJob::class)->handle(
        app(PujaBookingService::class), app(SettingsService::class)
    ))->toBe(0);
    $this->travel(73)->hours();
    expect(app(PujaAutoConfirmJob::class)->handle(
        app(PujaBookingService::class), app(SettingsService::class)
    ))->toBe(1);
    expect($booking->refresh()->customer_confirmed_at)->not->toBeNull()
        ->and(app(WalletService::class)->earningsWallet($provider->user)->refresh()->pending_paisa)->toBe(80000);
});
