<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Requests\AdminFeatureFlagRequest;
use App\Modules\Admin\Services\AdminManagementService;
use App\Modules\Platform\Models\FeatureFlag;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FeatureFlagController extends AdminController
{
    public function __construct(private readonly AdminManagementService $admin) {}

    public function index(Request $request): Response
    {
        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'state' => (string) $request->query('state', ''),
        ];
        $flags = FeatureFlag::query()
            ->when($filters['search'] !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('key', 'like', $this->like($filters['search']))
                ->orWhere('name', 'like', $this->like($filters['search']))))
            ->when(in_array($filters['state'], ['enabled', 'disabled'], true),
                fn ($q) => $q->where('is_enabled', $filters['state'] === 'enabled'))
            ->orderBy('key')
            ->paginate($this->perPage($request))->withQueryString();

        return Inertia::render('Admin/FeatureFlags/Index', [
            'flags' => $this->paginated($flags, fn (FeatureFlag $flag) => $this->props($flag)),
            'filters' => $filters,
            'can' => $this->abilities($request),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Admin/FeatureFlags/Form', ['flag' => null]);
    }

    public function store(AdminFeatureFlagRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['is_enabled'] = (bool) ($data['is_enabled'] ?? false);
        $this->admin->createFeatureFlag($request->user(), $data, $request);

        return redirect()->route('admin.feature-flags.index')
            ->with('success', __('app.admin.flag_created'));
    }

    public function edit(Request $request, FeatureFlag $featureFlag): Response
    {
        return Inertia::render('Admin/FeatureFlags/Form', ['flag' => $this->props($featureFlag)]);
    }

    public function update(AdminFeatureFlagRequest $request, FeatureFlag $featureFlag): RedirectResponse
    {
        $data = $request->validated();
        $data['is_enabled'] = (bool) ($data['is_enabled'] ?? false);
        $this->admin->updateFeatureFlag($request->user(), $featureFlag, $data, $request);

        return redirect()->route('admin.feature-flags.index')
            ->with('success', __('app.admin.flag_updated'));
    }

    public function toggle(Request $request, FeatureFlag $featureFlag): RedirectResponse
    {
        $flag = $this->admin->toggleFeatureFlag($request->user(), $featureFlag, $request);

        return back()->with('success', __($flag->is_enabled
            ? 'app.admin.flag_enabled' : 'app.admin.flag_disabled'));
    }

    public function destroy(Request $request, FeatureFlag $featureFlag): RedirectResponse
    {
        $this->admin->deleteFeatureFlag($request->user(), $featureFlag, $request);

        return redirect()->route('admin.feature-flags.index')
            ->with('success', __('app.admin.flag_deleted'));
    }

    /** @return array<string, mixed> */
    private function props(FeatureFlag $flag): array
    {
        return [
            'id' => $flag->id, 'key' => $flag->key, 'name' => $flag->name,
            'description' => $flag->description,
            'is_enabled' => (bool) $flag->is_enabled,
            'rollout_percentage' => $flag->rollout_percentage,
            'is_system' => $this->admin->isSeededFlag($flag),
            'updated_at' => $flag->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, bool> */
    private function abilities(Request $request): array
    {
        $user = $request->user();

        return [
            'create' => $user->hasPermission('feature-flags.create'),
            'update' => $user->hasPermission('feature-flags.update'),
            'delete' => $user->hasPermission('feature-flags.delete'),
        ];
    }
}
