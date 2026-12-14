<?php

namespace App\Modules\Stories\Services;

use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Settings\Services\SettingsService;
use App\Modules\Stories\Models\Story;
use App\Modules\Stories\Models\StoryReaction;
use App\Modules\Stories\Models\StoryView;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Phase 6 Module D — Astrologer Stories.
 *
 * Decisions (see docs/phase6-integration-stories.md):
 * - Expiry starts at APPROVAL (creation when stories.auto_approve), so
 *   moderation delay never eats the story's lifetime.
 * - Media is public marketing content on the `public` disk by default
 *   (setting stories.disk; set to `s3` for object storage). The disk is
 *   stored per row. KYC documents remain on the private `local` disk.
 * - Only approved + active + visible astrologers may create, and only
 *   their approved, unexpired stories are ever public.
 */
class StoryService
{
    public const PHOTO_MIMES = ['jpg', 'jpeg', 'png', 'webp'];

    public const VIDEO_MIMES = ['mp4', 'webm'];

    public function __construct(
        private readonly SettingsService $settings,
        private readonly AuditLogger $audit,
    ) {}

    // ---- Settings (DB-driven, safe defaults before seeding) ----

    public function expiryHours(): int
    {
        return max(1, (int) $this->settings->get('stories.expiry_hours', 24));
    }

    public function autoApprove(): bool
    {
        return (bool) $this->settings->get('stories.auto_approve', false);
    }

    public function maxPhotoMb(): int
    {
        return max(1, (int) $this->settings->get('stories.max_photo_mb', 5));
    }

    public function maxVideoMb(): int
    {
        return max(1, (int) $this->settings->get('stories.max_video_mb', 25));
    }

    public function captionMaxLength(): int
    {
        return max(1, (int) $this->settings->get('stories.caption_max_length', 280));
    }

    public function disk(): string
    {
        $disk = (string) $this->settings->get('stories.disk', 'public');

        return array_key_exists($disk, (array) config('filesystems.disks', [])) ? $disk : 'public';
    }

    /** @return array<string, mixed> limits shared with upload UIs */
    public function limits(): array
    {
        return [
            'max_photo_mb' => $this->maxPhotoMb(),
            'max_video_mb' => $this->maxVideoMb(),
            'caption_max_length' => $this->captionMaxLength(),
            'expiry_hours' => $this->expiryHours(),
            'auto_approve' => $this->autoApprove(),
            'photo_mimes' => self::PHOTO_MIMES,
            'video_mimes' => self::VIDEO_MIMES,
        ];
    }

    // ---- Creation ----

    /**
     * Validation rules for the upload payload. Size is enforced per media
     * type in create() (photo/video limits differ); the rule cap is the
     * larger of the two so oversize files fail validation cleanly.
     *
     * @return array<string, mixed>
     */
    public function uploadRules(): array
    {
        $maxKb = max($this->maxPhotoMb(), $this->maxVideoMb()) * 1024;

        return [
            'media' => ['required', 'file', 'mimes:'.implode(',', [...self::PHOTO_MIMES, ...self::VIDEO_MIMES]), "max:{$maxKb}"],
            'thumbnail' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'caption' => ['nullable', 'string', 'max:'.$this->captionMaxLength()],
        ];
    }

    public function mediaTypeFor(UploadedFile $file): string
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: (string) $file->extension());

        return in_array($ext, self::VIDEO_MIMES, true) ? 'video' : 'photo';
    }

    /**
     * Create a story for an approved+active astrologer.
     *
     * @throws ValidationException when the user is not an approved,
     *                             active astrologer, or the file exceeds its type limit.
     */
    public function create(User $user, UploadedFile $media, ?UploadedFile $thumbnail, ?string $caption): Story
    {
        $profile = $user->astrologerProfile;
        if (! $profile instanceof AstrologerProfile || $profile->status !== 'approved' || ! $profile->is_active) {
            throw ValidationException::withMessages([
                'media' => __('app.stories.errors.not_approved_astrologer'),
            ]);
        }

        $type = $this->mediaTypeFor($media);
        $limitMb = $type === 'video' ? $this->maxVideoMb() : $this->maxPhotoMb();
        if ($media->getSize() > $limitMb * 1024 * 1024) {
            throw ValidationException::withMessages([
                'media' => __('app.stories.errors.file_too_large', ['max' => $limitMb]),
            ]);
        }

        $disk = $this->disk();
        $dir = 'stories/'.$profile->id;
        $mediaPath = $media->store($dir, $disk);
        $thumbnailPath = $thumbnail?->store($dir.'/thumbs', $disk)
            // Photos double as their own thumbnail; videos need an
            // uploaded thumbnail (no server-side transcoding in Phase 6).
            ?? ($type === 'photo' ? $mediaPath : null);

        $auto = $this->autoApprove();

        return Story::create([
            'astrologer_profile_id' => $profile->id,
            'user_id' => $user->id,
            'media_type' => $type,
            'media_disk' => $disk,
            'media_path' => $mediaPath,
            'thumbnail_path' => $thumbnailPath,
            'caption' => $caption !== null && trim($caption) !== '' ? trim($caption) : null,
            'status' => $auto ? 'approved' : 'pending',
            'expires_at' => $auto ? now()->addHours($this->expiryHours()) : null,
            'view_count' => 0,
        ]);
    }

    // ---- Moderation ----

    /**
     * Approve / reject / remove. Approving (re)starts the expiry clock.
     * Every action is audit-logged.
     */
    public function moderate(Story $story, string $action, ?string $reason, User $actor, ?Request $request = null): Story
    {
        $status = match ($action) {
            'approve' => 'approved',
            'reject' => 'rejected',
            'remove' => 'removed',
            default => throw ValidationException::withMessages(['action' => __('app.stories.errors.invalid_action')]),
        };

        $old = $story->status;
        $story->forceFill([
            'status' => $status,
            'moderated_by' => $actor->id,
            'moderation_reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null,
            'moderated_at' => now(),
            'expires_at' => $status === 'approved' ? now()->addHours($this->expiryHours()) : null,
        ])->save();

        $this->audit->log(
            action: 'stories.'.$status,
            subject: $story,
            changes: ['old' => $old, 'new' => $status, 'reason' => $story->moderation_reason],
            actor: $actor,
            request: $request,
        );

        return $story->fresh(['astrologerProfile.user']);
    }

    // ---- Ownership ----

    /** Delete a story (row + media files). Caller checks ownership/permission. */
    public function delete(Story $story): void
    {
        $disk = $story->media_disk ?: 'public';
        $paths = array_filter(array_unique([$story->media_path, $story->thumbnail_path]));
        $story->delete(); // views/reactions cascade
        Storage::disk($disk)->delete($paths);
    }

    // ---- Views & reactions ----

    /**
     * Record a view, deduped by auth user or guest viewer token.
     * Returns [view_count, viewer_token] — a token is minted for guests
     * who did not send one so the client can persist and dedupe.
     *
     * @return array{view_count: int, counted: bool, viewer_token: ?string}
     */
    public function recordView(Story $story, ?User $viewer, ?string $viewerToken): array
    {
        if ($viewer === null && ($viewerToken === null || trim($viewerToken) === '')) {
            $viewerToken = Str::random(40);
        }
        $viewerToken = $viewer === null ? Str::limit(trim((string) $viewerToken), 64, '') : null;

        $inserted = DB::table('story_views')->insertOrIgnore([
            'story_id' => $story->id,
            'user_id' => $viewer?->id,
            'viewer_token' => $viewerToken,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($inserted > 0) {
            $story->increment('view_count');
        }

        return [
            'view_count' => (int) $story->fresh()->view_count,
            'counted' => $inserted > 0,
            'viewer_token' => $viewerToken,
        ];
    }

    /**
     * Toggle a reaction (auth only, enforced by controllers).
     *
     * @return array{reactions: array<string, int>, my_reactions: list<string>, active: bool}
     */
    public function toggleReaction(Story $story, User $user, string $reaction): array
    {
        if (! in_array($reaction, Story::REACTIONS, true)) {
            throw ValidationException::withMessages(['reaction' => __('app.stories.errors.invalid_reaction')]);
        }

        $existing = StoryReaction::query()
            ->where('story_id', $story->id)->where('user_id', $user->id)
            ->where('reaction', $reaction)->first();

        if ($existing) {
            $existing->delete();
            $active = false;
        } else {
            StoryReaction::create(['story_id' => $story->id, 'user_id' => $user->id, 'reaction' => $reaction]);
            $active = true;
        }

        return [
            'reactions' => $this->reactionCounts($story),
            'my_reactions' => $this->myReactions($story, $user),
            'active' => $active,
        ];
    }

    /** @return array<string, int> */
    public function reactionCounts(Story $story): array
    {
        $counts = array_fill_keys(Story::REACTIONS, 0);
        foreach ($story->reactions()->selectRaw('reaction, COUNT(*) as c')->groupBy('reaction')->get() as $row) {
            $counts[$row->reaction] = (int) $row->c;
        }

        return $counts;
    }

    /** @return list<string> */
    public function myReactions(Story $story, ?User $user): array
    {
        if ($user === null) {
            return [];
        }

        return $story->reactions()->where('user_id', $user->id)->pluck('reaction')->all();
    }

    // ---- Public payloads ----

    /**
     * Story rail: public stories grouped by astrologer, groups ordered by
     * latest story first, stories oldest-first inside a group (playback
     * order). has_unseen is per auth user, or per guest viewer token.
     *
     * @return list<array<string, mixed>>
     */
    public function rail(?User $viewer = null, ?string $viewerToken = null, ?int $astrologerProfileId = null): array
    {
        $stories = Story::query()->public()
            ->when($astrologerProfileId, fn ($q) => $q->where('astrologer_profile_id', $astrologerProfileId))
            ->with(['astrologerProfile.user'])
            ->withCount('reactions')
            ->orderBy('created_at')
            ->limit(500)
            ->get();

        if ($stories->isEmpty()) {
            return [];
        }

        $seenIds = $this->seenStoryIds($stories->pluck('id')->all(), $viewer, $viewerToken);
        $myReactions = $this->myReactionsFor($stories->pluck('id')->all(), $viewer);
        $counts = $this->reactionCountsFor($stories->pluck('id')->all());

        return $stories->groupBy('astrologer_profile_id')
            ->map(function ($group) use ($seenIds, $myReactions, $counts) {
                $profile = $group->first()->astrologerProfile;

                return [
                    'astrologer' => $this->astrologerArray($profile),
                    'has_unseen' => $group->contains(fn (Story $s) => ! in_array($s->id, $seenIds, true)),
                    'latest_at' => $group->max('created_at')?->toIso8601String(),
                    'stories' => $group->map(fn (Story $s) => $this->storyArray(
                        $s,
                        seen: in_array($s->id, $seenIds, true),
                        counts: $counts[$s->id] ?? array_fill_keys(Story::REACTIONS, 0),
                        mine: $myReactions[$s->id] ?? [],
                    ))->values()->all(),
                ];
            })
            ->sortByDesc('latest_at')
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    public function astrologerArray(AstrologerProfile $profile): array
    {
        return [
            'id' => $profile->id,
            'slug' => $profile->slug,
            'display_name' => $profile->display_name,
            'avatar_url' => $profile->user?->avatarUrl(),
            'profile_url' => '/astrologers/'.$profile->slug,
        ];
    }

    /**
     * @param  array<string, int>|null  $counts
     * @param  list<string>  $mine
     * @return array<string, mixed>
     */
    public function storyArray(Story $story, bool $seen = false, ?array $counts = null, array $mine = [], bool $includeModeration = false): array
    {
        $profile = $story->astrologerProfile;

        $data = [
            'id' => $story->id,
            'media_type' => $story->media_type,
            'media_url' => $story->mediaUrl(),
            'thumbnail_url' => $story->thumbnailUrl(),
            'caption' => $story->caption,
            'status' => $story->status,
            'view_count' => (int) $story->view_count,
            'seen' => $seen,
            'reactions' => $counts ?? $this->reactionCounts($story),
            'my_reactions' => $mine,
            'created_at' => $story->created_at?->toIso8601String(),
            'expires_at' => $story->expires_at?->toIso8601String(),
            'astrologer' => $profile ? $this->astrologerArray($profile) : null,
        ];

        if ($includeModeration) {
            $data['moderation_reason'] = $story->moderation_reason;
            $data['moderated_by'] = $story->moderated_by;
            $data['moderated_at'] = $story->moderated_at?->toIso8601String();
        }

        return $data;
    }

    // ---- Cleanup ----

    /**
     * Delete expired stories (media + rows; views/reactions cascade).
     * Scheduler-ready: call hourly from routes/console.php — see the
     * integration doc. Expired stories are already hidden everywhere by
     * the public scope; this only reclaims storage.
     */
    public function pruneExpired(): int
    {
        $count = 0;
        Story::query()->whereNotNull('expires_at')->where('expires_at', '<=', now())
            ->chunkById(100, function ($stories) use (&$count) {
                foreach ($stories as $story) {
                    $this->delete($story);
                    $count++;
                }
            });

        return $count;
    }

    // ---- Internals ----

    /**
     * @param  list<int>  $storyIds
     * @return list<int>
     */
    private function seenStoryIds(array $storyIds, ?User $viewer, ?string $viewerToken): array
    {
        if ($viewer === null && ($viewerToken === null || trim($viewerToken) === '')) {
            return [];
        }

        return StoryView::query()->whereIn('story_id', $storyIds)
            ->when($viewer, fn ($q) => $q->where('user_id', $viewer->id))
            ->when($viewer === null, fn ($q) => $q->where('viewer_token', trim((string) $viewerToken)))
            ->pluck('story_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @param  list<int>  $storyIds
     * @return array<int, list<string>>
     */
    private function myReactionsFor(array $storyIds, ?User $viewer): array
    {
        if ($viewer === null) {
            return [];
        }

        return StoryReaction::query()->whereIn('story_id', $storyIds)
            ->where('user_id', $viewer->id)->get()
            ->groupBy('story_id')
            ->map(fn ($rows) => $rows->pluck('reaction')->all())
            ->all();
    }

    /**
     * @param  list<int>  $storyIds
     * @return array<int, array<string, int>>
     */
    private function reactionCountsFor(array $storyIds): array
    {
        $out = [];
        $rows = StoryReaction::query()->whereIn('story_id', $storyIds)
            ->selectRaw('story_id, reaction, COUNT(*) as c')
            ->groupBy('story_id', 'reaction')->get();
        foreach ($rows as $row) {
            $out[$row->story_id] ??= array_fill_keys(Story::REACTIONS, 0);
            $out[$row->story_id][$row->reaction] = (int) $row->c;
        }

        return $out;
    }
}
