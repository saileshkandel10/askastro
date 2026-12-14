<?php

use App\Models\User;
use App\Modules\Ai\Contracts\AIProviderInterface;
use App\Modules\Ai\Exceptions\AiProviderException;
use App\Modules\Ai\Models\AiConversation;
use App\Modules\Ai\Models\AiMessage;
use App\Modules\Ai\Models\AiSubscription;
use App\Modules\Ai\Models\AiSubscriptionPlan;
use App\Modules\Ai\Models\AiUsageLog;
use App\Modules\Ai\Providers\OpenAiCompatibleProvider;
use App\Modules\Ai\Support\AiCompletion;
use App\Modules\Finance\Models\JournalEntry;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Settings\Services\SettingsService;
use Database\Seeders\AiSeeder;
use Database\Seeders\AstrologySeeder;
use Database\Seeders\FinanceSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Phase 6 Module A tests. Routes are registered here exactly as documented
 * in docs/phase6-integration-ai.md (the coordinator integrates them into
 * routes/web.php + routes/api.php; duplicate registration after that is
 * harmless). The AI provider is a container-bound fake — test double only,
 * no fabricated answers in app code.
 */
class AiAstroFakeProvider implements AIProviderInterface
{
    public int $calls = 0;

    /** @var list<array{role: string, content: string}> */
    public array $lastMessages = [];

    public bool $fail = false;

    public function key(): string
    {
        return 'fake';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function model(): ?string
    {
        return 'fake-model';
    }

    public function complete(array $messages, array $options = []): AiCompletion
    {
        $this->calls++;
        $this->lastMessages = $messages;
        if ($this->fail) {
            throw new AiProviderException('provider_unavailable', 'Fake provider failure.');
        }

        return new AiCompletion('Fake provider answer.', 10, 5, 15, false, 'fake', 'fake-model');
    }

    public function stream(array $messages, array $options, callable $onDelta): AiCompletion
    {
        $this->calls++;
        $this->lastMessages = $messages;
        if ($this->fail) {
            throw new AiProviderException('provider_unavailable', 'Fake provider failure.');
        }
        foreach (['Namaste ', 'from ', 'fake.'] as $chunk) {
            $onDelta($chunk);
        }

        return new AiCompletion('Namaste from fake.', 10, 5, 15, false, 'fake', 'fake-model');
    }
}

function aiRegisterRoutes(): void
{
    Route::middleware('web')->group(function () {
        Route::get('/ai-astro', [\App\Http\Controllers\Web\Ai\AiAstroController::class, 'index'])->name('ai.index');
        Route::middleware(['auth', 'permission:ai.use'])->prefix('ai-astro')->name('ai.')->group(function () {
            Route::post('/conversations', [\App\Http\Controllers\Web\Ai\AiAstroController::class, 'storeConversation'])->middleware('throttle:30,1')->name('conversations.store');
            Route::get('/conversations/{uuid}', [\App\Http\Controllers\Web\Ai\AiAstroController::class, 'showConversation'])->name('conversations.show');
            Route::delete('/conversations/{uuid}', [\App\Http\Controllers\Web\Ai\AiAstroController::class, 'destroyConversation'])->name('conversations.destroy');
            Route::post('/conversations/{uuid}/messages', [\App\Http\Controllers\Web\Ai\AiAstroController::class, 'send'])->middleware('throttle:30,1')->name('messages.store');
            Route::post('/conversations/{uuid}/stream', [\App\Http\Controllers\Web\Ai\AiAstroController::class, 'stream'])->middleware('throttle:30,1')->name('messages.stream');
            Route::post('/messages/{message}/feedback', [\App\Http\Controllers\Web\Ai\AiAstroController::class, 'feedback'])->name('messages.feedback');
            Route::get('/usage', [\App\Http\Controllers\Web\Ai\AiAstroController::class, 'usage'])->name('usage');
            Route::post('/subscribe', [\App\Http\Controllers\Web\Ai\AiAstroController::class, 'subscribe'])->middleware('throttle:10,1')->name('subscribe');
        });
        Route::middleware(['auth', 'permission:dashboard.admin.view'])->prefix('admin')->name('admin.')->group(function () {
            Route::get('/ai', [\App\Http\Controllers\Web\Admin\AiAdminController::class, 'index'])->middleware('permission:ai.admin.view')->name('ai.index');
            Route::put('/ai/settings', [\App\Http\Controllers\Web\Admin\AiAdminController::class, 'updateSettings'])->middleware('permission:ai.admin.update')->name('ai.settings.update');
            Route::post('/ai/plans', [\App\Http\Controllers\Web\Admin\AiAdminController::class, 'storePlan'])->middleware('permission:ai.admin.update')->name('ai.plans.store');
            Route::put('/ai/plans/{plan}', [\App\Http\Controllers\Web\Admin\AiAdminController::class, 'updatePlan'])->middleware('permission:ai.admin.update')->name('ai.plans.update');
            Route::delete('/ai/plans/{plan}', [\App\Http\Controllers\Web\Admin\AiAdminController::class, 'destroyPlan'])->middleware('permission:ai.admin.update')->name('ai.plans.destroy');
        });
    });

    Route::prefix('api/v1')->name('api.v1.')->group(function () {
        Route::middleware(['auth:sanctum', 'permission:ai.use'])->prefix('ai')->name('ai.')->group(function () {
            Route::get('/conversations', [\App\Http\Controllers\Api\V1\Ai\AiApiController::class, 'conversations'])->name('conversations.index');
            Route::post('/conversations', [\App\Http\Controllers\Api\V1\Ai\AiApiController::class, 'storeConversation'])->middleware('throttle:30,1')->name('conversations.store');
            Route::get('/conversations/{uuid}', [\App\Http\Controllers\Api\V1\Ai\AiApiController::class, 'showConversation'])->name('conversations.show');
            Route::delete('/conversations/{uuid}', [\App\Http\Controllers\Api\V1\Ai\AiApiController::class, 'destroyConversation'])->name('conversations.destroy');
            Route::post('/conversations/{uuid}/messages', [\App\Http\Controllers\Api\V1\Ai\AiApiController::class, 'send'])->middleware('throttle:30,1')->name('messages.store');
            Route::post('/conversations/{uuid}/stream', [\App\Http\Controllers\Api\V1\Ai\AiApiController::class, 'stream'])->middleware('throttle:30,1')->name('messages.stream');
            Route::post('/messages/{message}/feedback', [\App\Http\Controllers\Api\V1\Ai\AiApiController::class, 'feedback'])->name('messages.feedback');
            Route::get('/usage', [\App\Http\Controllers\Api\V1\Ai\AiApiController::class, 'usage'])->name('usage');
            Route::get('/plans', [\App\Http\Controllers\Api\V1\Ai\AiApiController::class, 'plans'])->name('plans');
            Route::get('/subscription', [\App\Http\Controllers\Api\V1\Ai\AiApiController::class, 'subscription'])->name('subscription');
            Route::post('/subscribe', [\App\Http\Controllers\Api\V1\Ai\AiApiController::class, 'subscribe'])->middleware('throttle:10,1')->name('subscribe');
        });
        Route::middleware(['auth:sanctum', 'permission:dashboard.admin.view'])->prefix('admin/ai')->name('admin.ai.')->group(function () {
            Route::get('/settings', [\App\Http\Controllers\Api\V1\Ai\AdminAiApiController::class, 'settings'])->middleware('permission:ai.admin.view')->name('settings');
            Route::put('/settings', [\App\Http\Controllers\Api\V1\Ai\AdminAiApiController::class, 'updateSettings'])->middleware('permission:ai.admin.update')->name('settings.update');
            Route::get('/plans', [\App\Http\Controllers\Api\V1\Ai\AdminAiApiController::class, 'plans'])->middleware('permission:ai.admin.view')->name('plans');
            Route::post('/plans', [\App\Http\Controllers\Api\V1\Ai\AdminAiApiController::class, 'storePlan'])->middleware('permission:ai.admin.update')->name('plans.store');
            Route::put('/plans/{plan}', [\App\Http\Controllers\Api\V1\Ai\AdminAiApiController::class, 'updatePlan'])->middleware('permission:ai.admin.update')->name('plans.update');
            Route::delete('/plans/{plan}', [\App\Http\Controllers\Api\V1\Ai\AdminAiApiController::class, 'destroyPlan'])->middleware('permission:ai.admin.update')->name('plans.destroy');
            Route::get('/usage', [\App\Http\Controllers\Api\V1\Ai\AdminAiApiController::class, 'usage'])->middleware('permission:ai.admin.view')->name('usage');
        });
    });
}

beforeEach(function () {
    $this->seed([FinanceSeeder::class, AstrologySeeder::class, AiSeeder::class]);
    aiRegisterRoutes();
});

function aiUser(string $role = 'customer'): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function aiEnable(?AiAstroFakeProvider $fake = null): AiAstroFakeProvider
{
    app(SettingsService::class)->set('ai.enabled', true);
    $fake ??= new AiAstroFakeProvider;
    app()->instance(AIProviderInterface::class, $fake);

    return $fake;
}

function aiProfile(User $user, array $overrides = [])
{
    return $user->birthProfiles()->create(array_merge([
        'name' => 'SecretNameXYZ',
        'gender' => 'female',
        'birth_date' => '1995-08-20',
        'birth_time' => '05:45',
        'time_unknown' => false,
        'time_accuracy' => 'exact',
        'birth_place' => 'SecretPlaceXYZ',
        'country_code' => 'NP',
        'latitude' => 28.2096,
        'longitude' => 83.9856,
        'timezone' => 'Asia/Kathmandu',
        'is_primary' => true,
    ], $overrides));
}

function aiConversation($test, User $user, array $payload = []): string
{
    $response = $test->actingAs($user)->postJson('/ai-astro/conversations', array_merge([
        'topic' => 'general', 'language' => 'en',
    ], $payload))->assertCreated();

    return $response->json('data.uuid');
}

function aiCredit(User $user, int $paisa): void
{
    $wallets = app(WalletService::class);
    $wallets->adjust($wallets->customerWallet($user), $paisa, 'test seed', 'ai-test-seed-'.Str::uuid());
}

function aiBalance(User $user): int
{
    return (int) app(WalletService::class)->customerWallet($user)->fresh()->available_paisa;
}

test('streaming chat assembles chunks, records usage and uses free allowance', function () {
    $fake = aiEnable();
    $user = aiUser();
    $profile = aiProfile($user);
    $uuid = aiConversation($this, $user, ['birth_profile_id' => $profile->id]);

    $response = $this->actingAs($user)->postJson("/ai-astro/conversations/{$uuid}/stream", [
        'content' => 'What does my chart say?',
        'client_uuid' => (string) Str::uuid(),
    ]);
    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('text/event-stream');
    $body = $response->streamedContent();
    expect($body)->toContain('"delta":"Namaste "')
        ->toContain('"delta":"fake."')
        ->toContain('"done":true')
        ->toContain('"message_id"');

    $assistant = AiMessage::where('role', 'assistant')->first();
    expect($assistant->content)->toBe('Namaste from fake.')
        ->and($assistant->charge_source)->toBe('free')
        ->and($assistant->charged_paisa)->toBe(0)
        ->and($assistant->total_tokens)->toBe(15)
        ->and($assistant->provider)->toBe('fake');
    expect(AiUsageLog::where('status', 'success')->where('source', 'free')->exists())->toBeTrue()
        ->and($fake->calls)->toBe(1);
});

test('unconfigured or disabled AI returns 503 and fabricates nothing', function () {
    $user = aiUser();
    $uuid = aiConversation($this, $user);

    // Disabled by default (seeded), no fake bound, no API key.
    $this->actingAs($user)->postJson("/ai-astro/conversations/{$uuid}/messages", ['content' => 'Hello'])
        ->assertStatus(503)->assertJsonPath('error.code', 'feature_unavailable');

    // Enabled but still no API key configured.
    app(SettingsService::class)->set('ai.enabled', true);
    $this->actingAs($user)->postJson("/ai-astro/conversations/{$uuid}/messages", ['content' => 'Hello'])
        ->assertStatus(503)->assertJsonPath('error.code', 'feature_unavailable');
    $this->actingAs($user)->postJson("/ai-astro/conversations/{$uuid}/stream", ['content' => 'Hello'])
        ->assertStatus(503)->assertJsonPath('error.code', 'feature_unavailable');

    expect(AiMessage::where('role', 'assistant')->count())->toBe(0)
        ->and(AiUsageLog::where('status', 'unconfigured')->count())->toBe(3);

    // Landing page renders honestly for guests.
    auth()->logout();
    $this->get('/ai-astro')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Ai/Index')->where('available', false)->where('isGuest', true));
});

test('free allowance exhaustion then paid wallet debit via ledger', function () {
    aiEnable();
    app(SettingsService::class)->set('ai.free_daily_allowance', 1);
    app(SettingsService::class)->set('ai.price_per_message_paisa', 500);
    $user = aiUser();
    aiCredit($user, 2000);
    $uuid = aiConversation($this, $user);

    $this->actingAs($user)->postJson("/ai-astro/conversations/{$uuid}/messages", [
        'content' => 'First', 'client_uuid' => (string) Str::uuid(),
    ])->assertCreated()->assertJsonPath('data.assistant_message.charge_source', 'free');
    expect(aiBalance($user))->toBe(2000);

    $this->actingAs($user)->postJson("/ai-astro/conversations/{$uuid}/messages", [
        'content' => 'Second', 'client_uuid' => (string) Str::uuid(),
    ])->assertCreated()
        ->assertJsonPath('data.assistant_message.charge_source', 'paid')
        ->assertJsonPath('data.assistant_message.charged_paisa', 500)
        ->assertJsonPath('data.usage.free_remaining_today', 0);
    expect(aiBalance($user))->toBe(1500);
    $entry = JournalEntry::where('idempotency_key', 'like', 'ai:message:%')->first();
    expect($entry)->not->toBeNull()
        ->and($entry->lines->sum('debit_paisa'))->toBe($entry->lines->sum('credit_paisa'));
});

test('insufficient balance blocks before the provider is called', function () {
    $fake = aiEnable();
    app(SettingsService::class)->set('ai.free_daily_allowance', 0);
    $user = aiUser();
    $uuid = aiConversation($this, $user);

    $this->actingAs($user)->postJson("/ai-astro/conversations/{$uuid}/messages", [
        'content' => 'Hello', 'client_uuid' => (string) Str::uuid(),
    ])->assertStatus(402)->assertJsonPath('error.code', 'insufficient_balance');

    expect($fake->calls)->toBe(0)
        ->and(AiMessage::where('role', 'assistant')->count())->toBe(0)
        ->and(aiBalance($user))->toBe(0);
});

test('provider failure reverses the debit and logs the failure', function () {
    $fake = aiEnable();
    $fake->fail = true;
    app(SettingsService::class)->set('ai.free_daily_allowance', 0);
    app(SettingsService::class)->set('ai.price_per_message_paisa', 500);
    $user = aiUser();
    aiCredit($user, 2000);
    $uuid = aiConversation($this, $user);

    $this->actingAs($user)->postJson("/ai-astro/conversations/{$uuid}/messages", [
        'content' => 'Hello', 'client_uuid' => (string) Str::uuid(),
    ])->assertStatus(502)->assertJsonPath('error.code', 'provider_unavailable');

    expect(aiBalance($user))->toBe(2000)
        ->and(JournalEntry::where('idempotency_key', 'like', 'reversal:%')->exists())->toBeTrue()
        ->and(AiMessage::where('role', 'assistant')->count())->toBe(0)
        ->and(AiMessage::where('role', 'user')->first()->status)->toBe('failed')
        ->and(AiMessage::where('role', 'user')->first()->charged_paisa)->toBe(0)
        ->and(AiUsageLog::where('status', 'failed')->exists())->toBeTrue();
});

test('subscription purchase is idempotent and its allowance is used', function () {
    aiEnable();
    app(SettingsService::class)->set('ai.free_daily_allowance', 0);
    $user = aiUser();
    aiCredit($user, 100000);
    $plan = AiSubscriptionPlan::where('slug', 'ai-monthly')->firstOrFail();
    $clientUuid = (string) Str::uuid();

    $this->actingAs($user)->postJson('/ai-astro/subscribe', [
        'plan_id' => $plan->id, 'client_uuid' => $clientUuid,
    ])->assertCreated()->assertJsonPath('data.subscription.plan.slug', 'ai-monthly');
    expect(aiBalance($user))->toBe(100000 - 29900);

    // Repeat with the same client_uuid: no second debit, no second row.
    $this->actingAs($user)->postJson('/ai-astro/subscribe', [
        'plan_id' => $plan->id, 'client_uuid' => $clientUuid,
    ])->assertCreated();
    expect(aiBalance($user))->toBe(100000 - 29900)
        ->and(AiSubscription::count())->toBe(1)
        ->and(AiSubscription::first()->price_snapshot_paisa)->toBe(29900);

    $uuid = aiConversation($this, $user);
    $this->actingAs($user)->postJson("/ai-astro/conversations/{$uuid}/messages", [
        'content' => 'Hello', 'client_uuid' => (string) Str::uuid(),
    ])->assertCreated()->assertJsonPath('data.assistant_message.charge_source', 'subscription');
    expect(aiBalance($user))->toBe(100000 - 29900);
});

test('chart context contains signs but never profile PII', function () {
    $fake = aiEnable();
    $user = aiUser();
    $profile = aiProfile($user);
    $uuid = aiConversation($this, $user, ['birth_profile_id' => $profile->id, 'topic' => 'birth_chart']);

    $this->actingAs($user)->postJson("/ai-astro/conversations/{$uuid}/messages", [
        'content' => 'Explain my lagna', 'client_uuid' => (string) Str::uuid(),
    ])->assertCreated();

    $payload = json_encode($fake->lastMessages);
    expect($payload)->toContain('lagna')
        ->toContain('current_dasha')
        ->toContain('current_transits')
        ->not->toContain('SecretNameXYZ')
        ->not->toContain('SecretPlaceXYZ')
        ->not->toContain('1995-08-20')
        ->not->toContain('05:45')
        ->not->toContain($user->email)
        ->not->toContain('28.2096');
    // A real sign from the calculated chart is present.
    $signs = ['aries', 'taurus', 'gemini', 'cancer', 'leo', 'virgo', 'libra', 'scorpio', 'sagittarius', 'capricorn', 'aquarius', 'pisces'];
    expect(collect($signs)->contains(fn ($s) => str_contains($payload, $s)))->toBeTrue();
});

test('marriage compatibility needs two profiles and sends both charts', function () {
    $fake = aiEnable();
    $user = aiUser();
    $a = aiProfile($user);
    $b = aiProfile($user, ['name' => 'PartnerXYZ', 'birth_date' => '1993-02-11', 'is_primary' => false]);

    $this->actingAs($user)->postJson('/ai-astro/conversations', [
        'topic' => 'marriage_compatibility', 'birth_profile_id' => $a->id,
    ])->assertUnprocessable();

    $uuid = aiConversation($this, $user, [
        'topic' => 'marriage_compatibility',
        'birth_profile_id' => $a->id,
        'second_birth_profile_id' => $b->id,
    ]);
    $this->actingAs($user)->postJson("/ai-astro/conversations/{$uuid}/messages", [
        'content' => 'Are we compatible?', 'client_uuid' => (string) Str::uuid(),
    ])->assertCreated();

    $payload = json_encode($fake->lastMessages);
    expect($payload)->toContain('chart_a')->toContain('chart_b')
        ->not->toContain('PartnerXYZ')->not->toContain('1993-02-11');
});

test('safeguard flags add disclaimer and safe-completion instruction', function () {
    $fake = aiEnable();
    $user = aiUser();
    $uuid = aiConversation($this, $user);

    $response = $this->actingAs($user)->postJson("/ai-astro/conversations/{$uuid}/messages", [
        'content' => 'Will I get cancer? Guarantee my lottery win please.',
        'client_uuid' => (string) Str::uuid(),
    ])->assertCreated();

    $assistant = AiMessage::where('role', 'assistant')->first();
    expect($assistant->safeguard_flags)->toContain('medical')->toContain('financial_guarantee')
        ->and($assistant->content)->toContain('AI-generated')
        ->and(json_encode($fake->lastMessages))->toContain('SAFEGUARD');
});

test('feedback and history ownership are enforced', function () {
    aiEnable();
    $user = aiUser();
    $other = aiUser();
    $uuid = aiConversation($this, $user);
    $this->actingAs($user)->postJson("/ai-astro/conversations/{$uuid}/messages", [
        'content' => 'Hello', 'client_uuid' => (string) Str::uuid(),
    ])->assertCreated();
    $assistant = AiMessage::where('role', 'assistant')->first();

    $this->actingAs($user)->postJson("/ai-astro/messages/{$assistant->id}/feedback", ['feedback' => 'up'])
        ->assertOk()->assertJsonPath('data.feedback', 'up');

    $this->actingAs($other)->getJson("/ai-astro/conversations/{$uuid}")->assertNotFound();
    $this->actingAs($other)->deleteJson("/ai-astro/conversations/{$uuid}")->assertNotFound();
    $this->actingAs($other)->postJson("/ai-astro/messages/{$assistant->id}/feedback", ['feedback' => 'down'])
        ->assertForbidden();
    expect(AiConversation::count())->toBe(1);

    $this->actingAs($user)->deleteJson("/ai-astro/conversations/{$uuid}")->assertOk();
    expect(AiConversation::count())->toBe(0);
});

test('daily cap and max message length are enforced', function () {
    $fake = aiEnable();
    app(SettingsService::class)->set('ai.daily_cap', 1);
    app(SettingsService::class)->set('ai.max_message_chars', 20);
    $user = aiUser();
    $uuid = aiConversation($this, $user);

    $this->actingAs($user)->postJson("/ai-astro/conversations/{$uuid}/messages", [
        'content' => str_repeat('x', 21), 'client_uuid' => (string) Str::uuid(),
    ])->assertUnprocessable();
    expect($fake->calls)->toBe(0);

    $this->actingAs($user)->postJson("/ai-astro/conversations/{$uuid}/messages", [
        'content' => 'Hello', 'client_uuid' => (string) Str::uuid(),
    ])->assertCreated();
    $this->actingAs($user)->postJson("/ai-astro/conversations/{$uuid}/messages", [
        'content' => 'Again', 'client_uuid' => (string) Str::uuid(),
    ])->assertStatus(429)->assertJsonPath('error.code', 'daily_cap_reached');
    expect($fake->calls)->toBe(1);
});

test('admin panel is permission-guarded and the API key is never exposed', function () {
    $customer = aiUser();
    $this->actingAs($customer)->get('/admin/ai')->assertForbidden();

    $admin = aiUser('admin');
    $this->actingAs($admin)->get('/admin/ai')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Ai/Index')
            ->has('settings')->has('plans')->has('analytics.summary'));

    $payload = [
        'enabled' => true,
        'provider' => 'openai_compatible',
        'base_url' => 'https://api.openai.com/v1',
        'api_key' => 'sk-secret-test-key',
        'model' => 'gpt-4o-mini',
        'system_prompt' => 'You are ASK ASTRO AI.',
        'prompt_en' => 'Reply in English.',
        'prompt_ne' => 'Reply in Nepali.',
        'prompt_hi' => 'Reply in Hindi.',
        'temperature' => 0.7,
        'max_tokens' => 800,
        'max_message_chars' => 2000,
        'daily_cap' => 50,
        'price_per_message_paisa' => 500,
        'free_daily_allowance' => 3,
        'subscription_enabled' => true,
        'cost_per_1k_tokens_paisa' => 10,
    ];
    $this->actingAs($admin)->put('/admin/ai/settings', $payload)->assertRedirect();

    $settings = app(SettingsService::class);
    expect($settings->get('ai.api_key'))->toBe('sk-secret-test-key')
        ->and($settings->isEncrypted('ai.api_key'))->toBeTrue()
        ->and($settings->all())->not->toHaveKey('ai.api_key');

    $token = $admin->createToken('test')->plainTextToken;
    $response = $this->withToken($token)->getJson('/api/v1/admin/ai/settings')
        ->assertOk()->assertJsonPath('data.api_key_configured', true)
        ->assertJsonPath('data.available', true);
    expect($response->getContent())->not->toContain('sk-secret-test-key');

    $this->withToken($token)->getJson('/api/v1/admin/ai/usage')->assertOk()
        ->assertJsonStructure(['data' => ['summary', 'by_day', 'top_users']]);

    // Customer token cannot reach admin API.
    $customerToken = $customer->createToken('test')->plainTextToken;
    $this->app['auth']->forgetGuards();
    $this->withToken($customerToken)->getJson('/api/v1/admin/ai/settings')->assertForbidden();
});

test('api v1 parity: conversations, send, usage, plans', function () {
    aiEnable();
    $user = aiUser();
    $token = $user->createToken('test')->plainTextToken;

    $uuid = $this->withToken($token)->postJson('/api/v1/ai/conversations', [
        'topic' => 'career', 'language' => 'ne',
    ])->assertCreated()->json('data.uuid');

    $this->withToken($token)->postJson("/api/v1/ai/conversations/{$uuid}/messages", [
        'content' => 'Mero career kasto chha?', 'client_uuid' => (string) Str::uuid(),
    ])->assertCreated()->assertJsonPath('data.assistant_message.charge_source', 'free');

    $this->withToken($token)->getJson('/api/v1/ai/usage')->assertOk()
        ->assertJsonPath('data.free_remaining_today', 2)
        ->assertJsonPath('data.available', true);
    $this->withToken($token)->getJson('/api/v1/ai/plans')->assertOk()->assertJsonCount(2, 'data');
    $this->withToken($token)->getJson('/api/v1/ai/conversations')->assertOk()->assertJsonCount(1, 'data');
    $this->withToken($token)->getJson("/api/v1/ai/conversations/{$uuid}")->assertOk()
        ->assertJsonCount(2, 'data.messages');
});

test('openai compatible provider parses responses, streams and maps errors', function () {
    $settings = app(SettingsService::class);
    $settings->set('ai.api_key', 'sk-test', null, null, 'ai', false, true);
    $settings->set('ai.base_url', 'https://provider.example/v1');
    $settings->set('ai.model', 'test-model');
    $provider = app(OpenAiCompatibleProvider::class);
    expect($provider->isConfigured())->toBeTrue();

    $sse = "data: {\"model\":\"test-model\",\"choices\":[{\"delta\":{\"content\":\"Hel\"}}]}\n\n"
        ."data: {\"choices\":[{\"delta\":{\"content\":\"lo\"}}]}\n\n"
        ."data: {\"choices\":[],\"usage\":{\"prompt_tokens\":2,\"completion_tokens\":1,\"total_tokens\":3}}\n\n"
        ."data: [DONE]\n\n";
    Http::fake(['provider.example/*' => Http::sequence()
        ->push([
            'model' => 'test-model',
            'choices' => [['message' => ['content' => 'Real provider text']]],
            'usage' => ['prompt_tokens' => 3, 'completion_tokens' => 4, 'total_tokens' => 7],
        ])
        ->push($sse, 200, ['Content-Type' => 'text/event-stream'])
        ->push(['error' => ['message' => 'bad key']], 401),
    ]);
    $completion = $provider->complete([['role' => 'user', 'content' => 'Hi']]);
    expect($completion->content)->toBe('Real provider text')
        ->and($completion->totalTokens)->toBe(7)
        ->and($completion->tokensEstimated)->toBeFalse();
    Http::assertSent(fn ($request) => $request->url() === 'https://provider.example/v1/chat/completions'
        && $request->hasHeader('Authorization', 'Bearer sk-test'));

    $deltas = [];
    $streamed = $provider->stream(
        [['role' => 'user', 'content' => 'Hi']],
        [],
        function (string $delta) use (&$deltas) {
            $deltas[] = $delta;
        },
    );
    expect($deltas)->toBe(['Hel', 'lo'])
        ->and($streamed->content)->toBe('Hello')
        ->and($streamed->totalTokens)->toBe(3);

    try {
        $provider->complete([['role' => 'user', 'content' => 'Hi']]);
        $this->fail('Expected AiProviderException');
    } catch (AiProviderException $e) {
        expect($e->errorCode)->toBe('provider_auth_error');
    }
});
