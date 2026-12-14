<?php

namespace App\Http\Controllers\Api\V1\Stories;

use App\Http\Controllers\Admin\StoryAdminController;
use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Stories\Models\Story;
use App\Modules\Stories\Services\StoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * API v1 parity for admin story moderation. List reuses the web admin
 * controller's JSON branch (single source of truth, like Phase 5).
 */
class AdminStoryApiController extends ApiController
{
    public function __construct(
        private readonly StoryService $stories,
        private readonly StoryAdminController $web,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $request->headers->set('Accept', 'application/json');

        return $this->web->index($request);
    }

    public function approve(Request $request, Story $story): JsonResponse
    {
        return $this->moderate($request, $story, 'approve');
    }

    public function reject(Request $request, Story $story): JsonResponse
    {
        return $this->moderate($request, $story, 'reject');
    }

    public function remove(Request $request, Story $story): JsonResponse
    {
        return $this->moderate($request, $story, 'remove');
    }

    private function moderate(Request $request, Story $story, string $action): JsonResponse
    {
        abort_unless($request->user()->hasPermission('stories.moderate'), 403);

        $data = $request->validate([
            'reason' => [Rule::requiredIf($action !== 'approve'), 'nullable', 'string', 'max:500'],
        ]);

        $story = $this->stories->moderate($story, $action, $data['reason'] ?? null, $request->user(), $request);

        return $this->success(['story' => $this->stories->storyArray($story, includeModeration: true)]);
    }
}
