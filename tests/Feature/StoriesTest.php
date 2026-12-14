<?php

use App\Http\Controllers\Admin\Phase6ReportsController;
use App\Http\Controllers\Admin\StoryAdminController;
use App\Http\Controllers\Api\V1\Stories\AdminStoryApiController;
use App\Http\Controllers\Api\V1\Stories\StoryApiController;
use App\Http\Controllers\Stories\StoryController;
use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Settings\Services\SettingsService;
use App\Modules\Stories\Models\Story;
use App\Modules\Stories\Services\StoryService;
use Database\Seeders\StoriesSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;

/*
 * Routes are registered here exactly as documented in
 * docs/phase6-integration-stories.md (coordinator wires routes/*).
 */

beforeEach(function () {
    $this->seed(StoriesSeeder::class);
    Storage::fake('public');

    Route::middleware('web')->group(function () {
        Route::get('/stories', [StoryController::class, 'index'])->name('stories.index');
        Route::get('/stories/rail', [StoryController::class, 'rail'])->name('stories.rail');
        Route::get('/stories/{story}', [StoryController::class, 'show'])->name('stories.show');
        Route::post('/stories/{story}/view', [StoryController::class, 'view'])->name('stories.view');
        Route::middleware('auth')->group(function () {
            Route::post('/stories/{story}/react', [StoryController::class, 'react'])->name('stories.react');
            Route::get('/astrologer/stories', [StoryController::class, 'mine'])
                ->middleware('permission:stories.create')->name('stories.mine');
            Route::post('/astrologer/stories', [StoryController::class, 'store'])
                ->middleware('permission:stories.create')->name('stories.store');
            Route::delete('/astrologer/stories/{story}', [StoryController::class, 'destroy'])
                ->middleware('permission:stories.create')->name('stories.destroy');
            Route::get('/admin/stories', [StoryAdminController::class, 'index'])
                ->middleware('permission:stories.admin.view')->name('admin.stories.index');
            Route::post('/admin/stories/{story}/approve', [StoryAdminController::class, 'approve'])
                ->middleware('permission:stories.moderate')->name('admin.stories.approve');
            Route::post('/admin/stories/{story}/reject', [StoryAdminController::class, 'reject'])
                ->middleware('permission:stories.moderate')->name('admin.stories.reject');
            Route::post('/admin/stories/{story}/remove', [StoryAdminController::class, 'remove'])
                ->middleware('permission:stories.moderate')->name('admin.stories.remove');
            Route::get('/admin/reports/phase6', [Phase6ReportsController::class, 'index'])
                ->name('admin.reports.phase6');
        });
    });

    Route::middleware('api')->prefix('api/v1')->group(function () {
        // Literal segments (rail, mine) must precede {story}.
        Route::get('/stories/rail', [StoryApiController::class, 'rail']);
        Route::middleware('auth:sanctum')->get('/stories/mine', [StoryApiController::class, 'mine']);
        Route::get('/stories/{story}', [StoryApiController::class, 'show']);
        Route::post('/stories/{story}/view', [StoryApiController::class, 'view']);
        Route::middleware('auth:sanctum')->group(function () {
            Route::post('/stories/{story}/react', [StoryApiController::class, 'react']);
            Route::post('/stories', [StoryApiController::class, 'store'])
                ->middleware('permission:stories.create');
            Route::delete('/stories/{story}', [StoryApiController::class, 'destroy'])
                ->middleware('permission:stories.create');
            Route::get('/admin/stories', [AdminStoryApiController::class, 'index'])
                ->middleware('permission:stories.admin.view');
            Route::post('/admin/stories/{story}/approve', [AdminStoryApiController::class, 'approve'])
                ->middleware('permission:stories.moderate');
            Route::post('/admin/stories/{story}/reject', [AdminStoryApiController::class, 'reject'])
                ->middleware('permission:stories.moderate');
            Route::post('/admin/stories/{story}/remove', [AdminStoryApiController::class, 'remove'])
                ->middleware('permission:stories.moderate');
        });
    });
});

function storyAstrologer(array $profileAttrs = []): AstrologerProfile
{
    $user = User::factory()->withRole('astrologer')->create();

    return AstrologerProfile::factory()->approved()->create([
        'user_id' => $user->id, ...$profileAttrs,
    ]);
}

function storyPhoto(string $name = 'story.jpg', int $kb = 200): UploadedFile
{
    return UploadedFile::fake()->image($name, 720, 1280)->size($kb);
}

function makeStory(AstrologerProfile $profile, array $attrs = []): Story
{
    return Story::create([
        'astrologer_profile_id' => $profile->id,
        'user_id' => $profile->user_id,
        'media_type' => 'photo',
        'media_disk' => 'public',
        'media_path' => 'stories/'.$profile->id.'/x.jpg',
        'thumbnail_path' => 'stories/'.$profile->id.'/x.jpg',
        'caption' => 'Morning blessings',
        'status' => 'approved',
        'expires_at' => now()->addHours(24),
        'view_count' => 0,
        ...$attrs,
    ]);
}

test('only approved active astrologers can create stories', function () {
    $profile = storyAstrologer();

    $this->actingAs($profile->user)
        ->post('/astrologer/stories', ['media' => storyPhoto(), 'caption' => 'Namaste'])
        ->assertRedirect();
    $story = Story::first();
    expect($story)->not->toBeNull()
        ->and($story->status)->toBe('pending') // moderation-gated by default
        ->and($story->expires_at)->toBeNull()  // expiry starts at approval
        ->and($story->media_type)->toBe('photo');
    Storage::disk('public')->assertExists($story->media_path);

    // Customer: no stories.create permission.
    $customer = User::factory()->withRole('customer')->create();
    $this->actingAs($customer)
        ->post('/astrologer/stories', ['media' => storyPhoto()])
        ->assertForbidden();

    // Pending (unapproved) astrologer profile, even with the role.
    $pending = storyAstrologer(['status' => 'pending', 'is_active' => false]);
    $this->actingAs($pending->user)
        ->postJson('/astrologer/stories', ['media' => storyPhoto()])
        ->assertUnprocessable()->assertJsonValidationErrors('media');

    // Suspended/inactive approved profile.
    $inactive = storyAstrologer(['is_active' => false]);
    $this->actingAs($inactive->user)
        ->postJson('/astrologer/stories', ['media' => storyPhoto()])
        ->assertUnprocessable()->assertJsonValidationErrors('media');

    expect(Story::count())->toBe(1);
});

test('upload validation enforces mime, per-type size and caption length', function () {
    $profile = storyAstrologer();

    // Wrong mime.
    $this->actingAs($profile->user)->postJson('/astrologer/stories', [
        'media' => UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf'),
    ])->assertUnprocessable()->assertJsonValidationErrors('media');

    // Photo over the 5MB default limit.
    $this->actingAs($profile->user)->postJson('/astrologer/stories', [
        'media' => storyPhoto('big.jpg', 6 * 1024),
    ])->assertUnprocessable()->assertJsonValidationErrors('media');

    // Video over the 25MB default limit.
    $this->actingAs($profile->user)->postJson('/astrologer/stories', [
        'media' => UploadedFile::fake()->create('big.mp4', 26 * 1024, 'video/mp4'),
    ])->assertUnprocessable()->assertJsonValidationErrors('media');

    // Caption too long (280 default).
    $this->actingAs($profile->user)->postJson('/astrologer/stories', [
        'media' => storyPhoto(), 'caption' => str_repeat('a', 281),
    ])->assertUnprocessable()->assertJsonValidationErrors('caption');

    // Valid video + webp photo pass.
    $this->actingAs($profile->user)->postJson('/astrologer/stories', [
        'media' => UploadedFile::fake()->create('clip.webm', 1024, 'video/webm'),
    ])->assertCreated()->assertJsonPath('data.story.media_type', 'video');
    $this->actingAs($profile->user)->postJson('/astrologer/stories', [
        'media' => UploadedFile::fake()->create('pic.webp', 100, 'image/webp'),
    ])->assertCreated()->assertJsonPath('data.story.media_type', 'photo');
});

test('pending rejected removed and expired stories are never public; approved are', function () {
    $profile = storyAstrologer();
    $approved = makeStory($profile);
    makeStory($profile, ['status' => 'pending', 'expires_at' => null]);
    makeStory($profile, ['status' => 'rejected', 'expires_at' => null]);
    makeStory($profile, ['status' => 'removed', 'expires_at' => null]);
    $expired = makeStory($profile, ['expires_at' => now()->subHour()]);

    $rail = $this->getJson('/stories/rail')->assertOk()->json('data.rail');
    expect($rail)->toHaveCount(1)
        ->and($rail[0]['astrologer']['slug'])->toBe($profile->slug)
        ->and($rail[0]['astrologer']['profile_url'])->toBe('/astrologers/'.$profile->slug)
        ->and($rail[0]['stories'])->toHaveCount(1)
        ->and($rail[0]['stories'][0]['id'])->toBe($approved->id)
        ->and($rail[0]['has_unseen'])->toBeTrue();

    $this->getJson("/stories/{$approved->id}")->assertOk();
    $this->getJson("/stories/{$expired->id}")->assertNotFound();

    // Time travel past expiry hides it everywhere.
    $this->travel(25)->hours();
    expect($this->getJson('/stories/rail')->json('data.rail'))->toBe([]);
    $this->getJson("/stories/{$approved->id}")->assertNotFound();
});

test('moderation sets expiry from approval time, requires permission and reason, and audits', function () {
    $profile = storyAstrologer();
    $story = makeStory($profile, ['status' => 'pending', 'expires_at' => null]);
    $moderator = User::factory()->withRole('content_manager')->create();
    $customer = User::factory()->withRole('customer')->create();

    // No permission.
    $this->actingAs($customer)->post("/admin/stories/{$story->id}/approve")->assertForbidden();
    $this->actingAs($customer)->get('/admin/stories')->assertForbidden();

    // Reject requires a reason.
    $this->actingAs($moderator)->postJson("/admin/stories/{$story->id}/reject", [])
        ->assertUnprocessable()->assertJsonValidationErrors('reason');

    // Moderation delay must not eat lifetime: approve 10h after creation.
    $this->travel(10)->hours();
    $this->actingAs($moderator)->get('/admin/stories?status=pending')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Stories/Index')->has('stories', 1));
    $this->actingAs($moderator)->post("/admin/stories/{$story->id}/approve")->assertRedirect();

    $story->refresh();
    expect($story->status)->toBe('approved')
        ->and($story->moderated_by)->toBe($moderator->id)
        ->and(now()->diffInHours($story->expires_at))->toBeGreaterThanOrEqual(23);
    $this->assertDatabaseHas('audit_logs', ['action' => 'stories.approved', 'actor_id' => $moderator->id]);

    // Remove with reason hides it again.
    $this->actingAs($moderator)->post("/admin/stories/{$story->id}/remove", ['reason' => 'Policy'])
        ->assertRedirect();
    expect($story->fresh()->status)->toBe('removed')
        ->and($story->fresh()->expires_at)->toBeNull()
        ->and($this->getJson('/stories/rail')->json('data.rail'))->toBe([]);
    $this->assertDatabaseHas('audit_logs', ['action' => 'stories.removed']);
});

test('auto-approve setting publishes immediately with expiry', function () {
    app(SettingsService::class)->set('stories.auto_approve', true);
    $profile = storyAstrologer();

    $this->actingAs($profile->user)->postJson('/astrologer/stories', ['media' => storyPhoto()])
        ->assertCreated()
        ->assertJsonPath('data.story.status', 'approved');

    $story = Story::first();
    expect($story->expires_at)->not->toBeNull()
        ->and($this->getJson('/stories/rail')->json('data.rail'))->toHaveCount(1);
});

test('views dedupe by user and guest token and update the cached count', function () {
    $profile = storyAstrologer();
    $story = makeStory($profile);
    $viewer = User::factory()->withRole('customer')->create();

    // Guest: token minted, then deduped.
    $first = $this->postJson("/stories/{$story->id}/view", [])->assertOk()->json('data');
    expect($first['counted'])->toBeTrue()->and($first['viewer_token'])->not->toBeEmpty()
        ->and($first['view_count'])->toBe(1);
    $this->postJson("/stories/{$story->id}/view", ['viewer_token' => $first['viewer_token']])
        ->assertOk()->assertJsonPath('data.counted', false)
        ->assertJsonPath('data.view_count', 1);

    // Auth user dedupes independently.
    $this->actingAs($viewer)->postJson("/stories/{$story->id}/view", [])
        ->assertOk()->assertJsonPath('data.view_count', 2);
    $this->actingAs($viewer)->postJson("/stories/{$story->id}/view", [])
        ->assertOk()->assertJsonPath('data.counted', false)
        ->assertJsonPath('data.view_count', 2);

    // has_unseen flips for the viewer who saw it.
    $rail = $this->actingAs($viewer)->getJson('/stories/rail')->json('data.rail');
    expect($rail[0]['has_unseen'])->toBeFalse()
        ->and($rail[0]['stories'][0]['seen'])->toBeTrue();
});

test('reactions toggle uniquely and require auth', function () {
    $profile = storyAstrologer();
    $story = makeStory($profile);
    $viewer = User::factory()->withRole('customer')->create();

    $this->postJson("/stories/{$story->id}/react", ['reaction' => 'heart'])->assertUnauthorized();

    $this->actingAs($viewer)->postJson("/stories/{$story->id}/react", ['reaction' => 'heart'])
        ->assertOk()->assertJsonPath('data.active', true)
        ->assertJsonPath('data.reactions.heart', 1)
        ->assertJsonPath('data.my_reactions', ['heart']);

    // Same reaction again toggles off; a different one coexists.
    $this->actingAs($viewer)->postJson("/stories/{$story->id}/react", ['reaction' => 'pray'])
        ->assertOk()->assertJsonPath('data.reactions.pray', 1);
    $this->actingAs($viewer)->postJson("/stories/{$story->id}/react", ['reaction' => 'heart'])
        ->assertOk()->assertJsonPath('data.active', false)
        ->assertJsonPath('data.reactions.heart', 0)
        ->assertJsonPath('data.my_reactions', ['pray']);

    $this->actingAs($viewer)->postJson("/stories/{$story->id}/react", ['reaction' => 'wow'])
        ->assertUnprocessable();
    $this->assertDatabaseCount('story_reactions', 1);
});

test('astrologer can delete only own stories', function () {
    $owner = storyAstrologer();
    $other = storyAstrologer();
    Storage::disk('public')->put('stories/'.$owner->id.'/x.jpg', 'img');
    $story = makeStory($owner);

    $this->actingAs($other->user)->delete("/astrologer/stories/{$story->id}")->assertForbidden();
    expect(Story::count())->toBe(1);

    $this->actingAs($owner->user)->delete("/astrologer/stories/{$story->id}")->assertRedirect();
    expect(Story::count())->toBe(0);
    Storage::disk('public')->assertMissing('stories/'.$owner->id.'/x.jpg');
});

test('api rail shape, create, react and admin moderation parity', function () {
    $profile = storyAstrologer();
    $story = makeStory($profile);

    $this->getJson('/api/v1/stories/rail')->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonStructure(['data' => ['rail' => [[
            'astrologer' => ['id', 'slug', 'display_name', 'avatar_url', 'profile_url'],
            'has_unseen', 'latest_at',
            'stories' => [['id', 'media_type', 'media_url', 'thumbnail_url', 'caption',
                'status', 'view_count', 'seen', 'reactions', 'my_reactions',
                'created_at', 'expires_at', 'astrologer']],
        ]]]]);

    Sanctum::actingAs($profile->user);
    $this->postJson('/api/v1/stories', ['media' => storyPhoto()])->assertCreated();
    $this->getJson('/api/v1/stories/mine')->assertOk()->assertJsonCount(2, 'data.stories');

    $viewer = User::factory()->withRole('customer')->create();
    Sanctum::actingAs($viewer);
    $this->postJson("/api/v1/stories/{$story->id}/react", ['reaction' => 'like'])
        ->assertOk()->assertJsonPath('data.reactions.like', 1);
    $this->postJson('/api/v1/stories', ['media' => storyPhoto()])->assertForbidden();

    $moderator = User::factory()->withRole('content_manager')->create();
    Sanctum::actingAs($moderator);
    $pending = Story::where('status', 'pending')->first();
    $this->getJson('/api/v1/admin/stories?status=pending')->assertOk()
        ->assertJsonCount(1, 'data.stories');
    $this->postJson("/api/v1/admin/stories/{$pending->id}/approve")->assertOk()
        ->assertJsonPath('data.story.status', 'approved');
});

test('pruneExpired deletes expired stories and media only', function () {
    $profile = storyAstrologer();
    Storage::disk('public')->put('stories/'.$profile->id.'/x.jpg', 'img');
    makeStory($profile, ['expires_at' => now()->subMinute()]);
    $live = makeStory($profile, ['media_path' => 'stories/'.$profile->id.'/live.jpg',
        'thumbnail_path' => null]);

    expect(app(StoryService::class)->pruneExpired())->toBe(1)
        ->and(Story::pluck('id')->all())->toBe([$live->id]);
    Storage::disk('public')->assertMissing('stories/'.$profile->id.'/x.jpg');
});

test('phase6 reports aggregate stories and guard missing sibling tables', function () {
    $profile = storyAstrologer();
    makeStory($profile);
    makeStory($profile, ['status' => 'pending', 'expires_at' => null]);
    $moderator = User::factory()->withRole('content_manager')->create();
    $customer = User::factory()->withRole('customer')->create();

    $this->actingAs($customer)->get('/admin/reports/phase6')->assertForbidden();

    $this->actingAs($moderator)->get('/admin/reports/phase6?days=7')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Reports/Phase6')
            ->where('report.days', 7)
            ->where('report.stories.available', true)
            ->where('report.stories.total', 2)
            ->where('report.stories.by_status.approved', 1)
            ->where('report.stories.by_status.pending', 1)
            ->has('report.ai.available')->has('report.live.available')->has('report.gifts.available'));

    // Invalid range falls back to 30.
    $this->actingAs($moderator)->getJson('/admin/reports/phase6?days=365')
        ->assertOk()->assertJsonPath('data.report.days', 30);
});
