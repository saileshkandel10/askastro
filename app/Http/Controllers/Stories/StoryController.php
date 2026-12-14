<?php

namespace App\Http\Controllers\Stories;

use App\Http\Controllers\Controller;
use App\Modules\Stories\Models\Story;
use App\Modules\Stories\Services\StoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Web stories surface. JSON actions return the shared
 * { success, data } envelope (same as consultations) so the Vue
 * rail/viewer components can call them with fetch.
 *
 * Route names/guards are wired by the coordinator — see
 * docs/phase6-integration-stories.md. Authorization is also enforced
 * here so a mis-wired route cannot leak pending stories.
 */
class StoryController extends Controller
{
    public function __construct(private readonly StoryService $stories) {}

    /** Public browse page (rail + viewer). */
    public function index(Request $request): Response
    {
        return Inertia::render('Stories/Index', [
            'rail' => $this->stories->rail($request->user(), $request->query('viewer_token')),
        ]);
    }

    /** Rail data endpoint (grouped by astrologer) for Home/profile mounts. */
    public function rail(Request $request): JsonResponse
    {
        $profileId = $request->query('astrologer_profile_id');

        return response()->json([
            'success' => true,
            'data' => [
                'rail' => $this->stories->rail(
                    $request->user(),
                    $request->query('viewer_token'),
                    $profileId !== null ? (int) $profileId : null,
                ),
            ],
        ]);
    }

    /** Viewer data for one public story. Pending/expired => 404. */
    public function show(Request $request, Story $story): JsonResponse
    {
        $story->loadMissing('astrologerProfile.user');
        abort_unless($story->isPublic(), 404);

        return response()->json([
            'success' => true,
            'data' => ['story' => $this->stories->storyArray(
                $story,
                mine: $this->stories->myReactions($story, $request->user()),
            )],
        ]);
    }

    /** Record a deduped view (auth user, or guest viewer_token). */
    public function view(Request $request, Story $story): JsonResponse
    {
        $story->loadMissing('astrologerProfile.user');
        abort_unless($story->isPublic(), 404);

        $data = $request->validate([
            'viewer_token' => ['nullable', 'string', 'max:64'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $this->stories->recordView($story, $request->user(), $data['viewer_token'] ?? null),
        ]);
    }

    /** Toggle a reaction. Auth only (route: auth middleware). */
    public function react(Request $request, Story $story): JsonResponse
    {
        $story->loadMissing('astrologerProfile.user');
        abort_unless($story->isPublic(), 404);

        $data = $request->validate([
            'reaction' => ['required', Rule::in(Story::REACTIONS)],
        ]);

        return response()->json([
            'success' => true,
            'data' => $this->stories->toggleReaction($story, $request->user(), $data['reaction']),
        ]);
    }

    /** Astrologer create/manage page (own stories, any status). */
    public function mine(Request $request): Response
    {
        $user = $request->user();
        $profile = $user->astrologerProfile;
        abort_unless($profile && $profile->status === 'approved' && $profile->is_active, 403);

        $stories = Story::query()->where('user_id', $user->id)
            ->with('astrologerProfile.user')->latest()->limit(100)->get()
            ->map(fn (Story $s) => $this->stories->storyArray($s, includeModeration: true))
            ->all();

        return Inertia::render('Stories/Manage', [
            'stories' => $stories,
            'limits' => $this->stories->limits(),
            'astrologer' => $this->stories->astrologerArray($profile),
        ]);
    }

    /** Upload a story (approved+active astrologers only; service enforces). */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validate($this->stories->uploadRules());

        $story = $this->stories->create(
            $request->user(),
            $request->file('media'),
            $request->file('thumbnail'),
            $data['caption'] ?? null,
        );
        $story->loadMissing('astrologerProfile.user');

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'data' => ['story' => $this->stories->storyArray($story, includeModeration: true)],
            ], 201);
        }

        return back()->with('success', __($story->status === 'approved'
            ? 'app.stories.published'
            : 'app.stories.submitted_for_review'));
    }

    /** Delete own story only. */
    public function destroy(Request $request, Story $story): JsonResponse|RedirectResponse
    {
        abort_unless($story->user_id === $request->user()->id, 403);
        $this->stories->delete($story);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'data' => ['deleted' => true]]);
        }

        return back()->with('success', __('app.stories.deleted'));
    }
}
