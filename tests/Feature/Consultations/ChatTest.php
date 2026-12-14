<?php

use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Consultations\Events\MessageReceipt;
use App\Modules\Consultations\Events\MessageSent;
use App\Modules\Consultations\Models\ChatMessage;
use App\Modules\Consultations\Services\ConsultationService;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Settings\Services\SettingsService;
use Database\Seeders\ConsultationSeeder;
use Database\Seeders\FinanceSeeder;
use Database\Seeders\MarketplaceSeeder;
use Illuminate\Contracts\Broadcasting\Factory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/* Phase 4 part B: chat service + HTTP + channel authorization. */

beforeEach(function () {
    $this->seed([FinanceSeeder::class, MarketplaceSeeder::class, ConsultationSeeder::class]);
});

function chatPair(): array
{
    $customer = User::factory()->create();
    $customer->assignRole('customer');
    $astrologer = User::factory()->create();
    $astrologer->assignRole('astrologer');
    $profile = AstrologerProfile::factory()->approved()->online()->create(['user_id' => $astrologer->id]);
    $wallets = app(WalletService::class);
    $wallets->adjust($wallets->customerWallet($customer), 100000, 'test funds', 'chat-fund-'.$customer->id);

    return [$customer, $astrologer, $profile];
}

function chatActiveSession(): array
{
    [$customer, $astrologer, $profile] = chatPair();
    $service = app(ConsultationService::class);
    $session = $service->createInstant($customer, $profile, 'chat');
    $service->accept($astrologer, $session);
    $service->markConnecting($session);
    $service->activate($session);

    return [$customer, $astrologer, $profile, $session->refresh()];
}

test('message send, dedupe by client_uuid, broadcast, stranger forbidden', function () {
    Event::fake([MessageSent::class]);
    [$customer, $astrologer, , $session] = chatActiveSession();
    $clientUuid = (string) Str::uuid();

    $response = $this->actingAs($customer)->postJson("/consultations/{$session->uuid}/messages", [
        'body' => 'Namaste, I have a question.',
        'client_uuid' => $clientUuid,
    ]);
    $response->assertCreated()
        ->assertJsonPath('data.message.body', 'Namaste, I have a question.')
        ->assertJsonPath('data.message.sender_role', 'customer')
        ->assertJsonPath('data.message.client_uuid', $clientUuid);
    Event::assertDispatched(MessageSent::class);

    // Retry with the same client_uuid returns the same message, no duplicate.
    $retry = $this->actingAs($customer)->postJson("/consultations/{$session->uuid}/messages", [
        'body' => 'Namaste, I have a question.',
        'client_uuid' => $clientUuid,
    ]);
    $retry->assertCreated()->assertJsonPath('data.message.id', $response->json('data.message.id'));
    expect(ChatMessage::where('consultation_session_id', $session->id)->count())->toBe(1);

    $stranger = User::factory()->create();
    $this->actingAs($stranger)->postJson("/consultations/{$session->uuid}/messages", ['body' => 'hi'])
        ->assertForbidden();
    $this->actingAs($stranger)->getJson("/consultations/{$session->uuid}/messages")->assertForbidden();
});

test('chat is read-only after completion and closed before connecting', function () {
    [$customer, $astrologer, $profile] = chatPair();
    $service = app(ConsultationService::class);
    $session = $service->createInstant($customer, $profile, 'chat');

    // requested: not open yet
    $this->actingAs($customer)->postJson("/consultations/{$session->uuid}/messages", ['body' => 'hi'])
        ->assertStatus(422)->assertJsonPath('error.code', 'consultation_state');

    $service->accept($astrologer, $session);
    // accepted: still not open (connecting/active only)
    $this->actingAs($customer)->postJson("/consultations/{$session->uuid}/messages", ['body' => 'hi'])
        ->assertStatus(422);

    $service->markConnecting($session);
    $this->actingAs($customer)->postJson("/consultations/{$session->uuid}/messages", ['body' => 'hi'])
        ->assertCreated();

    $service->activate($session);
    $service->end($customer, $session->refresh());
    // completed: read-only history
    $this->actingAs($customer)->postJson("/consultations/{$session->uuid}/messages", ['body' => 'more'])
        ->assertStatus(422);
    $this->actingAs($customer)->getJson("/consultations/{$session->uuid}/messages")
        ->assertOk()->assertJsonCount(1, 'data.messages');
});

test('history cursor pagination is newest-first', function () {
    [$customer, , , $session] = chatActiveSession();
    foreach (range(1, 5) as $i) {
        $this->actingAs($customer)->postJson("/consultations/{$session->uuid}/messages", [
            'body' => "message {$i}", 'client_uuid' => (string) Str::uuid(),
        ])->assertCreated();
    }

    $page1 = $this->actingAs($customer)->getJson("/consultations/{$session->uuid}/messages?limit=2")
        ->assertOk();
    expect(collect($page1->json('data.messages'))->pluck('body')->all())
        ->toBe(['message 5', 'message 4'])
        ->and($page1->json('data.has_more'))->toBeTrue();

    $cursor = $page1->json('data.next_cursor');
    $page2 = $this->actingAs($customer)
        ->getJson("/consultations/{$session->uuid}/messages?limit=2&before_id={$cursor}")
        ->assertOk();
    expect(collect($page2->json('data.messages'))->pluck('body')->all())
        ->toBe(['message 3', 'message 2']);

    $page3 = $this->actingAs($customer)
        ->getJson("/consultations/{$session->uuid}/messages?limit=2&before_id=".$page2->json('data.next_cursor'))
        ->assertOk();
    expect(collect($page3->json('data.messages'))->pluck('body')->all())->toBe(['message 1'])
        ->and($page3->json('data.has_more'))->toBeFalse()
        ->and($page3->json('data.next_cursor'))->toBeNull();
});

test('delivered and read receipts update other party messages and broadcast', function () {
    Event::fake([MessageReceipt::class]);
    [$customer, $astrologer, , $session] = chatActiveSession();

    $sent = $this->actingAs($astrologer)->postJson("/consultations/{$session->uuid}/messages", [
        'body' => 'Your chart shows...', 'client_uuid' => (string) Str::uuid(),
    ])->assertCreated();
    $messageId = $sent->json('data.message.id');

    // Sender marking own message read changes nothing.
    $this->actingAs($astrologer)->postJson("/consultations/{$session->uuid}/messages/read", [])
        ->assertOk()->assertJsonPath('data.updated', 0);

    $this->actingAs($customer)->postJson("/consultations/{$session->uuid}/messages/delivered", [
        'up_to_message_id' => $messageId,
    ])->assertOk()->assertJsonPath('data.updated', 1);
    expect(ChatMessage::find($messageId)->delivered_at)->not->toBeNull()
        ->and(ChatMessage::find($messageId)->read_at)->toBeNull();

    $this->actingAs($customer)->postJson("/consultations/{$session->uuid}/messages/read", [
        'up_to_message_id' => $messageId,
    ])->assertOk()->assertJsonPath('data.updated', 1);
    expect(ChatMessage::find($messageId)->read_at)->not->toBeNull();
    Event::assertDispatched(MessageReceipt::class, 2);
});

test('attachment upload validation, private storage and download authorization', function () {
    Storage::fake('local');
    [$customer, $astrologer, , $session] = chatActiveSession();

    $response = $this->actingAs($customer)->postJson("/consultations/{$session->uuid}/attachments", [
        'attachment' => UploadedFile::fake()->image('chart.png'),
        'client_uuid' => (string) Str::uuid(),
    ]);
    $response->assertCreated()
        ->assertJsonPath('data.message.type', 'image')
        ->assertJsonPath('data.message.attachments.0.original_name', 'chart.png');
    $attachmentId = $response->json('data.message.attachments.0.id');

    // Participants can download; strangers cannot.
    $this->actingAs($astrologer)
        ->get("/consultations/{$session->uuid}/attachments/{$attachmentId}/download")
        ->assertOk();
    $stranger = User::factory()->create();
    $this->actingAs($stranger)
        ->get("/consultations/{$session->uuid}/attachments/{$attachmentId}/download")
        ->assertForbidden();

    // Admin with messages.view can download and it is audit-logged.
    $admin = User::factory()->withRole('super_admin')->create();
    $this->actingAs($admin)
        ->get("/consultations/{$session->uuid}/attachments/{$attachmentId}/download")
        ->assertOk();
    expect(AuditLog::where('action', 'consultation.attachment_downloaded')
        ->where('actor_id', $admin->id)->exists())->toBeTrue();

    // Disallowed type and oversize are rejected.
    $this->actingAs($customer)->postJson("/consultations/{$session->uuid}/attachments", [
        'attachment' => UploadedFile::fake()->create('evil.exe', 10, 'application/x-msdownload'),
    ])->assertStatus(422);

    app(SettingsService::class)->set('consultation.chat_attachments_max_kb', 1);
    $this->actingAs($customer)->postJson("/consultations/{$session->uuid}/attachments", [
        'attachment' => UploadedFile::fake()->create('big.pdf', 50, 'application/pdf'),
    ])->assertStatus(422);
});

test('broadcasting auth: participant and messages.view admin allowed, stranger denied', function () {
    [, , , $session] = chatActiveSession();
    $customer = $session->customer;
    $stranger = User::factory()->create();
    $admin = User::factory()->withRole('super_admin')->create();

    // Real broadcaster (reverb driver = pusher protocol) with dummy creds;
    // re-register channel callbacks on this driver instance.
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-app',
    ]);
    app(Factory::class)->purge('reverb');
    require base_path('routes/channels.php');

    $payload = [
        'socket_id' => '123.456',
        'channel_name' => 'private-consultation.'.$session->uuid,
    ];

    $this->actingAs($customer)->postJson('/broadcasting/auth', $payload)
        ->assertOk()->assertJsonStructure(['auth']);
    $this->actingAs($admin)->postJson('/broadcasting/auth', $payload)
        ->assertOk()->assertJsonStructure(['auth']);
    $this->actingAs($stranger)->postJson('/broadcasting/auth', $payload)
        ->assertForbidden();

    // Existing user channel still works for its owner only.
    $this->actingAs($customer)->postJson('/broadcasting/auth', [
        'socket_id' => '123.456',
        'channel_name' => 'private-App.Models.User.'.$customer->id,
    ])->assertOk();
    $this->actingAs($stranger)->postJson('/broadcasting/auth', [
        'socket_id' => '123.456',
        'channel_name' => 'private-App.Models.User.'.$customer->id,
    ])->assertForbidden();
});
