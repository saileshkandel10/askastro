<?php

namespace App\Http\Controllers\Api\V1\Astrology;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\Web\Admin\AstrologyAdminController;
use App\Modules\Astrology\Models\AstrologyCalculationLog;
use App\Modules\Astrology\Models\HoroscopeContent;
use App\Modules\Astrology\Services\AstrologySettings;
use App\Modules\Astrology\Support\Vedic;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** API v1 parity: admin astrology settings/logs + horoscope content. */
class AdminAstrologyApiController extends ApiController
{
    public function __construct(
        private readonly AstrologySettings $astrologySettings,
        private readonly SettingsService $settings,
        private readonly AuditLogger $audit,
    ) {}

    public function settings(): JsonResponse
    {
        return $this->success($this->astrologySettings->adminArray());
    }

    public function updateSettings(Request $request): JsonResponse
    {
        // Same validation + persistence as the web admin panel.
        $web = new AstrologyAdminController($this->astrologySettings, $this->settings);
        $web->updateSettings($request);

        return $this->success($this->astrologySettings->adminArray());
    }

    public function logs(Request $request): JsonResponse
    {
        $status = $request->query('status');
        $paginator = AstrologyCalculationLog::query()
            ->when($status, fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate($this->perPage($request));

        return $this->success([
            'logs' => collect($paginator->items())->map(fn (AstrologyCalculationLog $log) => [
                'id' => $log->id,
                'provider' => $log->provider,
                'operation' => $log->operation,
                'status' => $log->status,
                'error' => $log->error,
                'duration_ms' => $log->duration_ms,
                'created_at' => $log->created_at?->toIso8601String(),
            ])->all(),
            'pagination' => $this->pagination($paginator),
            'usage' => [
                'total' => AstrologyCalculationLog::count(),
                'failures' => AstrologyCalculationLog::where('status', 'failure')->count(),
            ],
        ]);
    }

    // ---- Editorial horoscope content ----

    public function horoscopeIndex(Request $request): JsonResponse
    {
        $paginator = HoroscopeContent::query()
            ->when($request->query('period'), fn ($q, $v) => $q->where('period', $v))
            ->when($request->query('sign'), fn ($q, $v) => $q->where('sign', $v))
            ->when($request->query('locale'), fn ($q, $v) => $q->where('locale', $v))
            ->latest('starts_on')
            ->paginate($this->perPage($request));

        return $this->success([
            'contents' => collect($paginator->items())
                ->map(fn (HoroscopeContent $c) => $c->toPublicArray())->all(),
            'pagination' => $this->pagination($paginator),
        ]);
    }

    public function horoscopeStore(Request $request): JsonResponse
    {
        $data = $this->validatedHoroscope($request);
        $content = HoroscopeContent::create($data + ['created_by' => $request->user()->id]);
        $this->audit->log(action: 'horoscope.created', subject: $content, changes: $data, actor: $request->user(), request: $request);

        return $this->success($content->toPublicArray(), null, 201);
    }

    public function horoscopeUpdate(Request $request, HoroscopeContent $horoscope): JsonResponse
    {
        $data = $this->validatedHoroscope($request);
        $horoscope->update($data);
        $this->audit->log(action: 'horoscope.updated', subject: $horoscope, changes: $data, actor: $request->user(), request: $request);

        return $this->success($horoscope->fresh()->toPublicArray());
    }

    public function horoscopeDestroy(Request $request, HoroscopeContent $horoscope): JsonResponse
    {
        $this->audit->log(action: 'horoscope.deleted', subject: $horoscope, changes: $horoscope->toPublicArray(), actor: $request->user(), request: $request);
        $horoscope->delete();

        return $this->success(['deleted' => true]);
    }

    /** @return array<string, mixed> */
    private function validatedHoroscope(Request $request): array
    {
        $data = $request->validate([
            'period' => ['required', Rule::in(HoroscopeContent::PERIODS)],
            'sign' => ['required', Rule::in(Vedic::SIGNS)],
            'locale' => ['required', Rule::in(['en', 'ne', 'hi'])],
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:10000'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'is_published' => ['boolean'],
        ]);
        $data['is_published'] = (bool) ($data['is_published'] ?? false);

        return $data;
    }
}
