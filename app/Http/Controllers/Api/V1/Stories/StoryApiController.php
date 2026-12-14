<?php

namespace App\Http\Controllers\Api\V1\Stories;

use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Stories\Models\Story;
use App\Modules\Stories\Services\StoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * API v1 parity for stories (Flutter-ready): public rail/viewer/view,
 * auth react + create/list-own/delete. Same service + envelope as web.
 */
class StoryApiController extends ApiController
{
    public function __construct(private readonly StoryService $stories) {}

    /** GET /stories/rail — grouped by astrologer, latest group first. */
    public function rail(Request $request): JsonResponse
    {
        $profileId = $request->query('astrologer_profile_id');

        return $this->success([
            'rail' => $this->stories->rail(
                $request->user('sanctum'),
                $request->query('viewer_token'),
                $profileId !== null ? (int) $profileId : null,
            ),
        ]);
    }

    /** GET /stories/{story} — viewer data; pending/expired => 404. */
    public function show(Request $request, Story $story): JsonResponse
    {
        $story->loadMissing('astrologerProfile.user');
        abort_unless($story->isPublic(), 404);

        return $this->success(['story' => $this->stories->storyArray(
            $story,
            mine: $this->stories->myReactions($story, $request->user('sanctum')),
        )]);
    }

    /** POST /stories/{story}/view — deduped (auth or guest token). */
    public function view(Request $request, Story $story): JsonResponse
    {
        $story->loadMissing('astrologerProfile.user');
        abort_unless($story->isPublic(), 404);

        $data = $request->validate(['viewer_token' => ['nullable', 'string', 'max:64']]);

        return $this->success($this->stories->recordView(
            $story,
            $request->user('sanctum'),
            $data['viewer_token'] ?? null,
        ));
    }

    /** POST /stories/{story}/react — auth (sanctum), toggle. */
    public function react(Request $request, Story $story): JsonResponse
    {
        $story->loadMissing('astrologerProfile.user');
        abort_unless($story->isPublic(), 404);

        $data = $request->validate(['reaction' => ['required', Rule::in(Story::REACTIONS)]]);

        return $this->success($this->stories->toggleReaction($story, $request->user(), $data['reaction']));
    }

    /** GET /stories/mine — own stories, any status. */
    public function mine(Request $request): JsonResponse
    {
        $stories = Story::query()->where('user_id', $request->user()->id)
            ->with('astrologerProfile.user')->latest()->limit(100)->get()
            ->map(fn (Story $s) => $this->stories->storyArray($s, includeModeration: true))
            ->all();

        return $this->success(['stories' => $stories, 'limits' => $this->stories->limits()]);
    }

    /** POST /stories — approved+active astrologers only. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->stories->uploadRules());

        $story = $this->stories->create(
            $request->user(),
            $request->file('media'),
            $request->file('thumbnail'),
            $data['caption'] ?? null,
        );
        $story->loadMissing('astrologerProfile.user');

        return $this->success(
            ['story' => $this->stories->storyArray($story, includeModeration: true)],
            null,
            201,
        );
    }

    /** DELETE /stories/{story} — own story only. */
    public function destroy(Request $request, Story $story): JsonResponse
    {
        abort_unless($story->user_id === $request->user()->id, 403);
        $this->stories->delete($story);

        return $this->success(['deleted' => true]);
    }
}
