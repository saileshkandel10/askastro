<?php

use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerDocument;
use App\Modules\Astrologers\Models\AstrologerPricing;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Astrologers\Models\AstrologerReview;
use App\Modules\Astrologers\Models\Specialization;
use App\Modules\Astrologers\Notifications\AstrologerApplicationNotification;
use App\Modules\Platform\Models\Country;
use Database\Seeders\MarketplaceSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(MarketplaceSeeder::class);
});

function approvedAstrologer(array $attrs = []): AstrologerProfile
{
    $user = User::factory()->withRole('astrologer')->create();
    $profile = AstrologerProfile::factory()->approved()->create([
        'user_id' => $user->id, ...$attrs,
    ]);
    $profile->schedule()->create([]);

    return $profile;
}

function completeApplication(User $user): AstrologerProfile
{
    $profile = AstrologerProfile::factory()->create([
        'user_id' => $user->id, 'status' => 'draft',
        'display_name' => 'Guru Sharma', 'headline' => 'Vedic astrologer',
        'bio' => 'Twenty years of Jyotish practice.', 'experience_years' => 20,
        'payout_method' => 'bank', 'payout_account_name' => 'Guru Sharma',
        'payout_account_number' => '12345678901', 'payout_bank_name' => 'Test Bank',
        'agreement_accepted_at' => now(), 'agreement_version' => '1.0',
    ]);
    $profile->specializations()->attach(Specialization::where('slug', 'kundli')->first());
    $profile->languages()->create(['language_code' => 'ne', 'language_name' => 'नेपाली', 'proficiency' => 'native']);
    $profile->documents()->create([
        'type' => 'identity', 'original_name' => 'id.pdf', 'path' => 'astrologer-documents/x/id.pdf',
        'mime_type' => 'application/pdf', 'size_bytes' => 100,
    ]);
    $profile->schedule()->create([]);

    return $profile;
}

test('onboarding draft autosaves, validates on submit, and tracks status', function () {
    $customer = User::factory()->withRole('customer')->create();

    $this->actingAs($customer)->get('/astrologer/apply')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Astrologer/Apply')
            ->where('profile.status', 'draft'));

    // Incomplete submit fails validation.
    $this->actingAs($customer)->post('/astrologer/apply/submit', [])
        ->assertSessionHasErrors(['headline', 'specializations', 'documents', 'agreement']);

    $this->actingAs($customer)->put('/astrologer/apply', [
        'display_name' => 'Guru Sharma', 'headline' => 'Vedic astrologer',
        'bio' => 'Bio text', 'experience_years' => 10,
        'specializations' => ['kundli'],
        'languages' => [['code' => 'ne', 'name' => 'नेपाली', 'proficiency' => 'native']],
        'pricing' => [['service' => 'chat', 'rate_paisa' => 2500]],
        'payout_method' => 'bank', 'payout_account_name' => 'Guru Sharma',
        'payout_account_number' => '12345678901', 'accept_agreement' => true,
    ])->assertRedirect();

    Storage::fake('local');
    $this->actingAs($customer)->post('/astrologer/apply/documents', [
        'type' => 'identity',
        'file' => UploadedFile::fake()->create('id.pdf', 100, 'application/pdf'),
    ])->assertRedirect();
    expect(AstrologerDocument::count())->toBe(1);

    $this->actingAs($customer)->post('/astrologer/apply/submit', [])->assertRedirect();
    $profile = AstrologerProfile::where('user_id', $customer->id)->first();
    expect($profile->status)->toBe('pending')
        ->and($profile->profile_completion)->toBeGreaterThan(80)
        // Role NOT granted on application.
        ->and($customer->fresh()->hasRole('astrologer'))->toBeFalse()
        // Payout account encrypted at rest, masked in presenter.
        ->and($profile->getRawOriginal('payout_account_number'))->not->toContain('12345678901')
        ->and($profile->maskedPayoutAccount())->toBe('••••8901');
    $this->assertDatabaseHas('user_consents', [
        'user_id' => $customer->id, 'consent_type' => 'astrologer_agreement', 'granted' => true,
    ]);
    $this->assertDatabaseHas('astrologer_status_logs', [
        'astrologer_profile_id' => $profile->id, 'to_status' => 'pending',
    ]);
});

test('KYC approve grants role, logs, audits and notifies; suspend/reactivate cycle', function () {
    Notification::fake();
    $applicant = User::factory()->withRole('customer')->create();
    $profile = completeApplication($applicant);
    $profile->update(['status' => 'pending', 'submitted_at' => now()]);
    $admin = User::factory()->withRole('admin')->create();

    $this->actingAs($admin)->get('/admin/astrologers?status=pending')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Astrologers/Index')->has('astrologers', 1));
    $this->actingAs($admin)->get("/admin/astrologers/{$profile->id}")->assertOk();

    $this->actingAs($admin)->post("/admin/astrologers/{$profile->id}/approve")->assertRedirect();
    $profile->refresh();
    expect($profile->status)->toBe('approved')
        ->and($profile->is_active)->toBeTrue()
        ->and($applicant->fresh()->hasRole('astrologer'))->toBeTrue();
    $this->assertDatabaseHas('astrologer_status_logs', [
        'astrologer_profile_id' => $profile->id, 'from_status' => 'pending',
        'to_status' => 'approved', 'actor_id' => $admin->id,
    ]);
    $this->assertDatabaseHas('audit_logs', ['action' => 'astrologer.approved']);
    Notification::assertSentTo($applicant, AstrologerApplicationNotification::class);

    $this->actingAs($admin)->post("/admin/astrologers/{$profile->id}/suspend", ['reason' => 'Policy review'])
        ->assertRedirect();
    expect($profile->refresh()->status)->toBe('suspended')
        ->and($profile->isPublic())->toBeFalse();

    $this->actingAs($admin)->post("/admin/astrologers/{$profile->id}/reactivate")->assertRedirect();
    expect($profile->refresh()->status)->toBe('approved')
        ->and($profile->isPublic())->toBeTrue();
});

test('reject and request-corrections require reason and notify', function () {
    Notification::fake();
    $admin = User::factory()->withRole('admin')->create();

    $a = completeApplication(User::factory()->withRole('customer')->create());
    $a->update(['status' => 'pending']);
    $this->actingAs($admin)->post("/admin/astrologers/{$a->id}/request-corrections", [])
        ->assertSessionHasErrors('reason');
    $this->actingAs($admin)->post("/admin/astrologers/{$a->id}/request-corrections", ['reason' => 'Clearer ID photo'])
        ->assertRedirect();
    expect($a->refresh()->status)->toBe('corrections_requested')
        ->and($a->review_notes)->toBe('Clearer ID photo');

    // Applicant can edit + resubmit after corrections.
    $this->actingAs($a->user)->post('/astrologer/apply/submit', [])->assertRedirect();
    expect($a->refresh()->status)->toBe('pending');

    $this->actingAs($admin)->post("/admin/astrologers/{$a->id}/reject", ['reason' => 'Unverifiable'])
        ->assertRedirect();
    expect($a->refresh()->status)->toBe('rejected');
    Notification::assertSentTo($a->user, AstrologerApplicationNotification::class);
});

test('document viewer is admin-only and audit-logged', function () {
    Storage::fake('local');
    Storage::disk('local')->put('astrologer-documents/x/id.pdf', 'fake-pdf');
    $applicant = User::factory()->withRole('customer')->create();
    $profile = completeApplication($applicant);
    $document = $profile->documents()->first();
    $admin = User::factory()->withRole('admin')->create();
    $other = User::factory()->withRole('customer')->create();

    $this->get("/admin/astrologer-documents/{$document->id}")->assertRedirect('/login');
    $this->actingAs($other)->get("/admin/astrologer-documents/{$document->id}")->assertForbidden();
    $this->actingAs($other)->get("/astrologer/apply/documents/{$document->id}/download")->assertForbidden();
    $this->actingAs($applicant)->get("/astrologer/apply/documents/{$document->id}/download")->assertOk();
    $this->actingAs($admin)->get("/admin/astrologer-documents/{$document->id}")->assertOk();
    $this->assertDatabaseHas('audit_logs', ['action' => 'astrologer.document_viewed']);
});

test('only approved active visible astrologers are publicly discoverable', function () {
    $visible = approvedAstrologer(['display_name' => 'Visible Guru']);
    $pending = AstrologerProfile::factory()->pending()->create(['display_name' => 'Pending Guru']);
    $suspended = approvedAstrologer(['display_name' => 'Suspended Guru', 'status' => 'suspended', 'is_active' => false]);
    $hidden = approvedAstrologer(['display_name' => 'Hidden Guru', 'is_visible' => false]);

    $this->get('/astrologers')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Astrologers/Index')->has('astrologers', 1)
            ->where('astrologers.0.slug', $visible->slug));
    $this->get("/astrologers/{$visible->slug}")->assertOk();
    $this->get("/astrologers/{$pending->slug}")->assertNotFound();
    $this->get("/astrologers/{$suspended->slug}")->assertNotFound();
    $this->get("/astrologers/{$hidden->slug}")->assertNotFound();

    $this->getJson('/api/v1/astrologers')->assertOk()->assertJsonPath('data.pagination.total', 1);
    $this->getJson("/api/v1/astrologers/{$pending->slug}")->assertNotFound();
});

test('search filters sorting and pagination use real queries', function () {
    $nepal = Country::firstOrCreate(['iso2' => 'NP'], ['name' => 'Nepal', 'is_active' => true]);
    $kundli = Specialization::where('slug', 'kundli')->first();
    $vastu = Specialization::where('slug', 'vastu')->first();

    $a = approvedAstrologer(['display_name' => 'Alpha Jyotishi', 'experience_years' => 20, 'rating_average' => 4.9, 'rating_count' => 10, 'country_id' => $nepal->id]);
    $a->specializations()->attach($kundli);
    $a->languages()->create(['language_code' => 'ne', 'language_name' => 'नेपाली']);
    AstrologerPricing::create(['astrologer_profile_id' => $a->id, 'service' => 'chat', 'rate_paisa' => 2000]);

    $b = approvedAstrologer(['display_name' => 'Beta Vastu', 'experience_years' => 5, 'rating_average' => 4.0, 'rating_count' => 2, 'online_status' => 'online']);
    $b->specializations()->attach($vastu);
    $b->languages()->create(['language_code' => 'en', 'language_name' => 'English']);
    AstrologerPricing::create(['astrologer_profile_id' => $b->id, 'service' => 'chat', 'rate_paisa' => 5000]);

    $this->getJson('/api/v1/astrologers?q=Alpha')->assertJsonPath('data.pagination.total', 1);
    $this->getJson('/api/v1/astrologers?specialization=kundli')->assertJsonPath('data.pagination.total', 1);
    $this->getJson('/api/v1/astrologers?language=en')->assertJsonPath('data.pagination.total', 1);
    $this->getJson('/api/v1/astrologers?online=1')->assertJsonPath('data.pagination.total', 1);
    $this->getJson('/api/v1/astrologers?min_rating=4.5')->assertJsonPath('data.pagination.total', 1);
    $this->getJson('/api/v1/astrologers?min_experience=10')->assertJsonPath('data.pagination.total', 1);
    $this->getJson("/api/v1/astrologers?country_id={$nepal->id}")->assertJsonPath('data.pagination.total', 1);
    $this->getJson('/api/v1/astrologers?service=chat&max_price=3000')->assertJsonPath('data.pagination.total', 1);

    $sorted = $this->getJson('/api/v1/astrologers?sort=price_asc')->json('data.astrologers');
    expect($sorted[0]['display_name'])->toBe('Alpha Jyotishi');
    $sorted = $this->getJson('/api/v1/astrologers?sort=rating')->json('data.astrologers');
    expect($sorted[0]['display_name'])->toBe('Alpha Jyotishi');
    $this->getJson('/api/v1/astrologers?per_page=5')->assertJsonPath('data.pagination.per_page', 5);
});

test('favorites toggle and list', function () {
    $profile = approvedAstrologer();
    $customer = User::factory()->withRole('customer')->create();

    $this->actingAs($customer)->post("/astrologers/{$profile->slug}/favorite")->assertRedirect();
    $this->assertDatabaseHas('astrologer_favorites', [
        'user_id' => $customer->id, 'astrologer_profile_id' => $profile->id,
    ]);
    $this->actingAs($customer)->get('/favorites')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('astrologers', 1));

    $token = $customer->createToken('test')->plainTextToken;
    $this->withToken($token)->postJson("/api/v1/astrologers/{$profile->slug}/favorite")
        ->assertOk()->assertJsonPath('data.is_favorite', false);
    $this->assertDatabaseMissing('astrologer_favorites', ['user_id' => $customer->id]);
});

test('online switch persists and reflects publicly; reviews aggregate', function () {
    $profile = approvedAstrologer();
    $this->actingAs($profile->user)->post('/astrologer/online-status', ['online_status' => 'online'])
        ->assertRedirect();
    expect($profile->refresh()->online_status)->toBe('online')
        ->and($profile->last_seen_at)->not->toBeNull();
    $this->getJson('/api/v1/astrologers?online=1')->assertJsonPath('data.pagination.total', 1);

    AstrologerReview::factory()->create(['astrologer_profile_id' => $profile->id, 'rating' => 5, 'status' => 'published']);
    AstrologerReview::factory()->create(['astrologer_profile_id' => $profile->id, 'rating' => 3, 'status' => 'published']);
    AstrologerReview::factory()->create(['astrologer_profile_id' => $profile->id, 'rating' => 1, 'status' => 'pending']);
    $profile->refresh();
    expect($profile->rating_count)->toBe(2)
        ->and((float) $profile->rating_average)->toBe(4.0);
    $this->get("/astrologers/{$profile->slug}")->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('reviews', 2));
});

test('admin specializations and pricing rules CRUD via web and api', function () {
    $admin = User::factory()->withRole('admin')->create();
    $customer = User::factory()->withRole('customer')->create();

    $this->actingAs($customer)->get('/admin/specializations')->assertForbidden();
    $this->actingAs($admin)->post('/admin/specializations', [
        'slug' => 'gemology', 'name_en' => 'Gemology', 'name_ne' => 'रत्नशास्त्र', 'name_hi' => 'रत्नशास्त्र',
    ])->assertRedirect();
    $this->assertDatabaseHas('specializations', ['slug' => 'gemology']);

    $token = $admin->createToken('test')->plainTextToken;
    $this->withToken($token)->postJson('/api/v1/admin/pricing-rules', [
        'scope' => 'promotional', 'service' => 'chat', 'rate_paisa' => 999,
        'starts_at' => now()->subDay()->toDateTimeString(), 'ends_at' => now()->addDay()->toDateTimeString(),
    ])->assertCreated();
    $this->assertDatabaseHas('pricing_rules', ['scope' => 'promotional', 'rate_paisa' => 999]);
    $this->assertDatabaseHas('audit_logs', ['action' => 'pricing_rule.created']);
});
