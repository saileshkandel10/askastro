<?php

namespace App\Http\Controllers\Admin;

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
 * Admin story moderation queue. Routes are permission-guarded
 * (stories.admin.view for the list, stories.moderate for actions) and
 * the same checks are repeated here. Every moderation action is
 * audit-logged by StoryService.
 */
class StoryAdminController extends Controller
{
    public function __construct(private readonly StoryService $stories) {}

    public function index(Request $request): Response|JsonResponse
    {
        abort_unless($request->user()->hasAnyPermission(['stories.admin.view', 'stories.moderate']), 403);

        $filters = [
            'status' => $request->query('status'),
            'media_type' => $request->query('media_type'),
            'search' => $request->query('search'),
        ];

        $paginator = Story::query()
            ->with(['astrologerProfile.user', 'moderator'])
            ->when($filters['status'], fn ($q, $v) => $q->where('status', $v))
            ->when($filters['media_type'], fn ($q, $v) => $q->where('media_type', $v))
            ->when($filters['search'], fn ($q, $v) => $q->where(function ($inner) use ($v) {
                $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], trim($v)).'%';
                $inner->where('caption', 'like', $like)
                    ->orWhereHas('astrologerProfile', fn ($p) => $p->where('display_name', 'like', $like));
            }))
            ->latest()
            ->paginate(min(max((int) $request->query('per_page', 20), 5), 100))
            ->withQueryString();

        $items = collect($paginator->items())
            ->map(fn (Story $s) => $this->stories->storyArray($s, includeModeration: true))
            ->all();
        $counts = Story::query()->selectRaw('status, COUNT(*) as c')->groupBy('status')
            ->pluck('c', 'status')->map(fn ($c) => (int) $c)->all();

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'data' => [
                'stories' => $items,
                'counts' => $counts,
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                ],
            ]]);
        }

        return Inertia::render('Admin/Stories/Index', [
            'stories' => $items,
            'counts' => $counts,
            'filters' => $filters,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function approve(Request $request, Story $story): JsonResponse|RedirectResponse
    {
        return $this->moderate($request, $story, 'approve');
    }

    public function reject(Request $request, Story $story): JsonResponse|RedirectResponse
    {
        return $this->moderate($request, $story, 'reject');
    }

    public function remove(Request $request, Story $story): JsonResponse|RedirectResponse
    {
        return $this->moderate($request, $story, 'remove');
    }

    private function moderate(Request $request, Story $story, string $action): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->hasPermission('stories.moderate'), 403);

        $data = $request->validate([
            'reason' => [Rule::requiredIf($action !== 'approve'), 'nullable', 'string', 'max:500'],
        ]);

        $story = $this->stories->moderate($story, $action, $data['reason'] ?? null, $request->user(), $request);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'data' => [
                'story' => $this->stories->storyArray($story, includeModeration: true),
            ]]);
        }

        $flashKey = ['approve' => 'approved', 'reject' => 'rejected', 'remove' => 'removed'][$action];

        return back()->with('success', __('app.stories.admin.'.$flashKey));
    }
}
