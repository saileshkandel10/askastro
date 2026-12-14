<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Astrology\Models\AstrologyCalculationLog;
use App\Modules\Astrology\Services\AstrologySettings;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin astrology panel: provider settings + encrypted credentials,
 * ayanamsa, chart display, report template/pricing, cache settings,
 * API usage and failed-calculation logs.
 */
class AstrologyAdminController extends Controller
{
    public function __construct(
        private readonly AstrologySettings $astrologySettings,
        private readonly SettingsService $settings,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Admin/Astrology/Index', [
            'settings' => $this->astrologySettings->adminArray(),
            'usage' => $this->usage(),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'provider' => ['required', Rule::in(['builtin', 'vedicastroapi'])],
            'ayanamsa' => ['required', Rule::in(['lahiri', 'raman', 'kp', 'fagan_bradley'])],
            'chart_style' => ['required', Rule::in(['north', 'south'])],
            'cache_ttl_minutes' => ['required', 'integer', 'min:0', 'max:10080'],
            'fallback_to_builtin' => ['boolean'],
            'kundli_price_paisa' => ['required', 'integer', 'min:0'],
            'matchmaking_price_paisa' => ['required', 'integer', 'min:0'],
            'report_template' => ['required', Rule::in(['standard', 'detailed'])],
            'vedicastroapi_key' => ['nullable', 'string', 'max:500'],
            'vedicastroapi_base_url' => ['nullable', 'url', 'max:255'],
        ]);

        $actor = $request->user();
        $map = [
            'astrology.provider' => $data['provider'],
            'astrology.ayanamsa' => $data['ayanamsa'],
            'astrology.chart_style' => $data['chart_style'],
            'astrology.cache_ttl_minutes' => $data['cache_ttl_minutes'],
            'astrology.fallback_to_builtin' => (bool) ($data['fallback_to_builtin'] ?? false),
            'astrology.kundli_price_paisa' => $data['kundli_price_paisa'],
            'astrology.matchmaking_price_paisa' => $data['matchmaking_price_paisa'],
            'astrology.report_template' => $data['report_template'],
        ];
        if (! empty($data['vedicastroapi_base_url'])) {
            $map['astrology.vedicastroapi_base_url'] = $data['vedicastroapi_base_url'];
        }
        foreach ($map as $key => $value) {
            $this->settings->set($key, $value, $actor, $request, 'astrology');
        }
        // Blank key = unchanged; a supplied key is stored encrypted and
        // audit-logged redacted by SettingsService.
        if (! empty($data['vedicastroapi_key'])) {
            $this->settings->set(
                'astrology.vedicastroapi_key', $data['vedicastroapi_key'],
                $actor, $request, 'astrology', false, true,
            );
        }

        return back()->with('success', __('app.astrology.admin.settings_saved'));
    }

    /** @return array<string, mixed> */
    private function usage(): array
    {
        $byProvider = AstrologyCalculationLog::query()
            ->selectRaw('provider, COUNT(*) as total, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as failures', ['failure'])
            ->groupBy('provider')
            ->get()
            ->map(fn ($row) => [
                'provider' => $row->provider,
                'total' => (int) $row->total,
                'failures' => (int) $row->failures,
            ])->all();

        return [
            'total' => AstrologyCalculationLog::count(),
            'failures' => AstrologyCalculationLog::where('status', 'failure')->count(),
            'by_provider' => $byProvider,
            'recent_failures' => AstrologyCalculationLog::query()
                ->where('status', 'failure')->latest()->limit(20)->get()
                ->map(fn (AstrologyCalculationLog $log) => [
                    'id' => $log->id,
                    'provider' => $log->provider,
                    'operation' => $log->operation,
                    'error' => $log->error,
                    'created_at' => $log->created_at?->toIso8601String(),
                ])->all(),
            'recent' => AstrologyCalculationLog::query()->latest()->limit(20)->get()
                ->map(fn (AstrologyCalculationLog $log) => [
                    'id' => $log->id,
                    'provider' => $log->provider,
                    'operation' => $log->operation,
                    'status' => $log->status,
                    'duration_ms' => $log->duration_ms,
                    'created_at' => $log->created_at?->toIso8601String(),
                ])->all(),
        ];
    }
}
