<?php

namespace App\Http\Controllers\Api\V1\Ai;

use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Ai\Models\AiSubscriptionPlan;
use App\Modules\Ai\Services\AiAdminService;
use App\Modules\Ai\Services\AiSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API v1 parity for the admin AI Astro panel: settings (API key write-only,
 * never returned), plans CRUD, usage analytics. Guarded by
 * ai.admin.view / ai.admin.update here and in route middleware.
 */
class AdminAiApiController extends ApiController
{
    public function __construct(
        private readonly AiSettings $aiSettings,
        private readonly AiAdminService $admin,
    ) {}

    public function settings(Request $request): JsonResponse
    {
        abort_unless($request->user()?->hasPermission('ai.admin.view'), 403);

        return $this->success($this->aiSettings->adminArray());
    }

    public function updateSettings(Request $request): JsonResponse
    {
        abort_unless($request->user()?->hasPermission('ai.admin.update'), 403);
        $data = $request->validate(AiAdminService::settingsRules());

        return $this->success($this->admin->updateSettings($data, $request->user(), $request));
    }

    public function plans(Request $request): JsonResponse
    {
        abort_unless($request->user()?->hasPermission('ai.admin.view'), 403);

        return $this->success(
            AiSubscriptionPlan::query()->orderBy('sort')->orderBy('price_paisa')->get()
                ->map(fn (AiSubscriptionPlan $p) => $p->toPublicArray())->all()
        );
    }

    public function storePlan(Request $request): JsonResponse
    {
        abort_unless($request->user()?->hasPermission('ai.admin.update'), 403);
        $data = $request->validate(AiAdminService::planRules());

        return $this->success($this->admin->createPlan($data, $request->user(), $request)->toPublicArray(), null, 201);
    }

    public function updatePlan(Request $request, AiSubscriptionPlan $plan): JsonResponse
    {
        abort_unless($request->user()?->hasPermission('ai.admin.update'), 403);
        $data = $request->validate(AiAdminService::planRules($plan));

        return $this->success($this->admin->updatePlan($plan, $data, $request->user(), $request)->toPublicArray());
    }

    public function destroyPlan(Request $request, AiSubscriptionPlan $plan): JsonResponse
    {
        abort_unless($request->user()?->hasPermission('ai.admin.update'), 403);
        $this->admin->deletePlan($plan, $request->user(), $request);

        return $this->success(['deleted' => true]);
    }

    public function usage(Request $request): JsonResponse
    {
        abort_unless($request->user()?->hasPermission('ai.admin.view'), 403);

        return $this->success($this->admin->analytics());
    }
}
