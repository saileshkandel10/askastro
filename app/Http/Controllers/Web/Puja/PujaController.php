<?php

namespace App\Http\Controllers\Web\Puja;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Services\PublicDataCache;
use App\Modules\Puja\Exceptions\PujaException;
use App\Modules\Puja\Models\PujaCategory;
use App\Modules\Puja\Services\PujaCatalogService;
use App\Modules\Puja\Services\PujaPresenter;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Public e-Puja discovery + service detail (booking form). */
class PujaController extends Controller
{
    public function __construct(
        private readonly PujaCatalogService $catalog,
        private readonly SettingsService $settings,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->only(['search', 'category', 'mode', 'region', 'max_price_paisa', 'sort']);
        $services = $this->catalog->discover($filters, 12);

        return Inertia::render('Puja/Index', [
            'services' => collect($services->items())->map(fn ($s) => PujaPresenter::service($s))->all(),
            'pagination' => [
                'current_page' => $services->currentPage(), 'last_page' => $services->lastPage(),
                'per_page' => $services->perPage(), 'total' => $services->total(),
            ],
            'categories' => PublicDataCache::pujaCategories()
                ->map(fn ($c) => PujaPresenter::category($c))->all(),
            'filters' => $filters,
            'enabled' => (bool) $this->settings->get('puja.enabled', true),
        ]);
    }

    public function show(Request $request, string $slug): Response
    {
        try {
            $service = $this->catalog->publicService($slug);
        } catch (PujaException) {
            abort(404);
        }

        return Inertia::render('Puja/Show', [
            'service' => PujaPresenter::service($service),
            'policy' => [
                'full_refund_hours' => (int) $this->settings->get('puja.cancel_full_refund_hours', 72),
                'partial_refund_hours' => (int) $this->settings->get('puja.cancel_partial_refund_hours', 24),
                'partial_refund_percent' => (int) $this->settings->get('puja.cancel_partial_refund_percent', 50),
            ],
            'lead_hours' => (int) $this->settings->get('puja.booking_lead_hours', 12),
        ]);
    }
}
