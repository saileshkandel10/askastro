<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Ai\Models\AiSubscriptionPlan;
use App\Modules\Ai\Services\AiAdminService;
use App\Modules\Ai\Services\AiSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin AI Astro panel at /admin/ai: provider settings (API key write-only,
 * encrypted, never rendered), subscription plans CRUD and usage analytics.
 * Guarded by ai.admin.view / ai.admin.update here and in route middleware.
 */
class AiAdminController extends Controller
{
    public function __construct(
        private readonly AiSettings $aiSettings,
        private readonly AiAdminService $admin,
    ) {}

    public function index(Request $request): Response
    {
        abort_unless($request->user()?->hasPermission('ai.admin.view'), 403);

        return Inertia::render('Admin/Ai/Index', [
            'settings' => $this->aiSettings->adminArray(),
            'plans' => AiSubscriptionPlan::query()->orderBy('sort')->orderBy('price_paisa')->get()
                ->map(fn (AiSubscriptionPlan $p) => $p->toPublicArray())->all(),
            'analytics' => $this->admin->analytics(),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->hasPermission('ai.admin.update'), 403);
        $data = $request->validate(AiAdminService::settingsRules());
        $this->admin->updateSettings($data, $request->user(), $request);

        return back()->with('success', __('app.ai.admin.settings_saved'));
    }

    public function storePlan(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->hasPermission('ai.admin.update'), 403);
        $data = $request->validate(AiAdminService::planRules());
        $this->admin->createPlan($data, $request->user(), $request);

        return back()->with('success', __('app.ai.admin.plan_saved'));
    }

    public function updatePlan(Request $request, AiSubscriptionPlan $plan): RedirectResponse
    {
        abort_unless($request->user()?->hasPermission('ai.admin.update'), 403);
        $data = $request->validate(AiAdminService::planRules($plan));
        $this->admin->updatePlan($plan, $data, $request->user(), $request);

        return back()->with('success', __('app.ai.admin.plan_saved'));
    }

    public function destroyPlan(Request $request, AiSubscriptionPlan $plan): RedirectResponse
    {
        abort_unless($request->user()?->hasPermission('ai.admin.update'), 403);
        $this->admin->deletePlan($plan, $request->user(), $request);

        return back()->with('success', __('app.ai.admin.plan_deleted'));
    }
}
