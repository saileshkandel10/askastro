<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\AdminFeatureFlagRequest;
use App\Modules\Admin\Services\AdminManagementService;
use App\Modules\Platform\Models\FeatureFlag;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** API v1 admin feature flags. */
class AdminFeatureFlagController extends ApiController
{
    public function __construct(private readonly AdminManagementService $admin) {}

    public function index(Request $request): JsonResponse
    {
        return $this->success([
            'feature_flags' => FeatureFlag::query()->orderBy('key')->get()
                ->map(fn (FeatureFlag $f) => $this->props($f))->all(),
        ]);
    }

    public function store(AdminFeatureFlagRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['is_enabled'] = (bool) ($data['is_enabled'] ?? false);
        $flag = $this->admin->createFeatureFlag($request->user(), $data, $request);

        return $this->success(['feature_flag' => $this->props($flag)], __('app.admin.flag_created'), 201);
    }

    public function update(AdminFeatureFlagRequest $request, FeatureFlag $featureFlag): JsonResponse
    {
        $data = $request->validated();
        $data['is_enabled'] = (bool) ($data['is_enabled'] ?? false);
        $flag = $this->admin->updateFeatureFlag($request->user(), $featureFlag, $data, $request);

        return $this->success(['feature_flag' => $this->props($flag)], __('app.admin.flag_updated'));
    }

    public function toggle(Request $request, FeatureFlag $featureFlag): JsonResponse
    {
        $flag = $this->admin->toggleFeatureFlag($request->user(), $featureFlag, $request);

        return $this->success(['feature_flag' => $this->props($flag)]);
    }

    public function destroy(Request $request, FeatureFlag $featureFlag): JsonResponse
    {
        $this->admin->deleteFeatureFlag($request->user(), $featureFlag, $request);

        return $this->success(message: __('app.admin.flag_deleted'));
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
        ];
    }
}
