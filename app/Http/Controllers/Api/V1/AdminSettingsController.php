<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\UpdateSettingsRequest;
use App\Modules\Settings\Models\Setting;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Configuration center API: flat settings (backwards compatible) plus
 * groupedSettings (encrypted masked) and settingGroups metadata.
 * PUT or POST (POST for multipart logo/favicon uploads).
 */
class AdminSettingsController extends ApiController
{
    public function __construct(private readonly SettingsService $settings) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('viewAny', Setting::class), 403, __('auth.unauthorized'));

        return $this->success($this->payload());
    }

    public function update(UpdateSettingsRequest $request): JsonResponse
    {
        $changed = $this->settings->updateMany(
            $request->normalizedSettings(),
            actor: $request->user(),
            request: $request,
        );

        return $this->success(
            [...$this->payload(), 'changed_keys' => $changed],
            message: __('app.admin.saved'),
        );
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        return [
            'settings' => $this->settings->all(),
            'grouped_settings' => $this->settings->grouped(),
            'setting_groups' => $this->settings->groupMeta(),
        ];
    }
}
