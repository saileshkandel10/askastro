<?php

namespace App\Http\Controllers\Web\Puja;

use App\Http\Controllers\Concerns\PujaResponses;
use App\Http\Controllers\Controller;
use App\Modules\Puja\Exceptions\PujaException;
use App\Modules\Puja\Models\PujaAddon;
use App\Modules\Puja\Models\PujaBooking;
use App\Modules\Puja\Models\PujaCategory;
use App\Modules\Puja\Models\PujaPackage;
use App\Modules\Puja\Models\PujaProvider;
use App\Modules\Puja\Models\PujaService;
use App\Modules\Puja\Services\PujaBookingService;
use App\Modules\Puja\Services\PujaCatalogService;
use App\Modules\Puja\Services\PujaPresenter;
use App\Modules\Puja\Services\PujaProviderService;
use App\Modules\Puja\Services\PujaValidation;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Admin e-Puja: catalog, provider review, assignments, bookings, refunds, disputes, reports. */
class AdminPujaController extends Controller
{
    use PujaResponses;

    public function __construct(
        private readonly PujaCatalogService $catalog,
        private readonly PujaProviderService $providers,
        private readonly PujaBookingService $bookings,
    ) {}

    public function index(Request $request): Response
    {
        $bookings = PujaBooking::query()->with(['addons', 'events', 'evidence', 'provider.user', 'customer'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('search'), fn ($q, $s) => $q->where('reference', 'like', '%'.$s.'%'))
            ->latest()->paginate(20)->withQueryString();

        return Inertia::render('Admin/Puja/Index', [
            'bookings' => collect($bookings->items())->map(fn ($b) => PujaPresenter::booking($b, true))->all(),
            'pagination' => ['current_page' => $bookings->currentPage(), 'last_page' => $bookings->lastPage(), 'total' => $bookings->total()],
            'filters' => $request->only(['status', 'search']),
            'providers' => PujaProvider::query()->where('status', 'approved')->with('user')->get()
                ->map(fn ($p) => PujaPresenter::provider($p, true))->all(),
            'reports' => self::reports(),
        ]);
    }

    public static function reports(): array
    {
        $byStatus = PujaBooking::query()->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');

        return [
            'bookings_total' => PujaBooking::count(),
            'by_status' => $byStatus,
            'gross_paisa' => (int) PujaBooking::query()->whereNotNull('paid_at')->sum('total_paisa'),
            'refunded_paisa' => (int) PujaBooking::query()->sum('refund_paisa'),
            'cancellation_fees_paisa' => (int) PujaBooking::query()->sum('cancellation_fee_paisa'),
            'providers_approved' => PujaProvider::query()->where('status', 'approved')->count(),
            'providers_pending' => PujaProvider::query()->whereIn('status', ['submitted', 'under_review'])->count(),
            'services_active' => PujaService::query()->where('is_active', true)->count(),
            'disputes_open' => PujaBooking::query()->where('status', 'DISPUTED')->count(),
            'awaiting_assignment' => PujaBooking::query()->where('status', 'AWAITING_ASSIGNMENT')->count(),
        ];
    }

    public function catalog(Request $request): Response
    {
        return Inertia::render('Admin/Puja/Catalog', [
            'categories' => PujaCategory::query()->orderBy('sort_order')->get()->map(fn ($c) => PujaPresenter::category($c, true))->all(),
            'services' => PujaService::query()->with(['category', 'packages', 'addons'])->orderBy('sort_order')->get()
                ->map(fn ($s) => PujaPresenter::service($s, true))->all(),
        ]);
    }

    public function providers(Request $request): Response
    {
        $providers = PujaProvider::query()->with(['user', 'documents', 'services'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest()->paginate(20)->withQueryString();

        return Inertia::render('Admin/Puja/Providers', [
            'providers' => collect($providers->items())->map(fn ($p) => PujaPresenter::provider($p, true))->all(),
            'pagination' => ['current_page' => $providers->currentPage(), 'last_page' => $providers->lastPage(), 'total' => $providers->total()],
            'filters' => ['status' => $request->query('status')],
        ]);
    }

    // ---- catalog mutations ----
    public function storeCategory(Request $request)
    {
        $data = $request->validate(PujaValidation::category());

        return $this->wrap($request, fn () => ['category' => PujaPresenter::category($this->catalog->saveCategory($data, null, $request->user()), true)], '/admin/puja/catalog', 'category_saved', 201);
    }

    public function updateCategory(Request $request, PujaCategory $category)
    {
        $data = $request->validate(PujaValidation::category());

        return $this->wrap($request, fn () => ['category' => PujaPresenter::category($this->catalog->saveCategory($data, $category, $request->user()), true)], '/admin/puja/catalog', 'category_saved');
    }

    public function destroyCategory(Request $request, PujaCategory $category)
    {
        return $this->wrap($request, function () use ($request, $category) {
            $this->catalog->deleteCategory($category, $request->user());

            return null;
        }, '/admin/puja/catalog', 'category_deleted');
    }

    public function storeService(Request $request)
    {
        $data = $request->validate(PujaValidation::service());

        return $this->wrap($request, fn () => ['service' => PujaPresenter::service($this->catalog->saveService($data, null, $request->user()), true)], '/admin/puja/catalog', 'service_saved', 201);
    }

    public function updateService(Request $request, PujaService $service)
    {
        $data = $request->validate(PujaValidation::service());

        return $this->wrap($request, fn () => ['service' => PujaPresenter::service($this->catalog->saveService($data, $service, $request->user()), true)], '/admin/puja/catalog', 'service_saved');
    }

    public function destroyService(Request $request, PujaService $service)
    {
        return $this->wrap($request, function () use ($request, $service) {
            $this->catalog->deleteService($service, $request->user());

            return null;
        }, '/admin/puja/catalog', 'service_deleted');
    }

    public function storePackage(Request $request, PujaService $service)
    {
        $data = $request->validate(PujaValidation::package());

        return $this->wrap($request, fn () => ['package' => PujaPresenter::package($this->catalog->savePackage($service, $data, null, $request->user()), true)], '/admin/puja/catalog', 'package_saved', 201);
    }

    public function updatePackage(Request $request, PujaPackage $package)
    {
        $data = $request->validate(PujaValidation::package());

        return $this->wrap($request, fn () => ['package' => PujaPresenter::package($this->catalog->savePackage($package->service, $data, $package, $request->user()), true)], '/admin/puja/catalog', 'package_saved');
    }

    public function destroyPackage(Request $request, PujaPackage $package)
    {
        return $this->wrap($request, function () use ($request, $package) {
            $this->catalog->deletePackage($package, $request->user());

            return null;
        }, '/admin/puja/catalog', 'package_deleted');
    }

    public function storeAddon(Request $request, PujaService $service)
    {
        $data = $request->validate(PujaValidation::addon());

        return $this->wrap($request, fn () => ['addon' => PujaPresenter::addon($this->catalog->saveAddon($service, $data, null, $request->user()), true)], '/admin/puja/catalog', 'addon_saved', 201);
    }

    public function updateAddon(Request $request, PujaAddon $addon)
    {
        $data = $request->validate(PujaValidation::addon());

        return $this->wrap($request, fn () => ['addon' => PujaPresenter::addon($this->catalog->saveAddon($addon->service, $data, $addon, $request->user()), true)], '/admin/puja/catalog', 'addon_saved');
    }

    public function destroyAddon(Request $request, PujaAddon $addon)
    {
        return $this->wrap($request, function () use ($request, $addon) {
            $this->catalog->deleteAddon($addon, $request->user());

            return null;
        }, '/admin/puja/catalog', 'addon_deleted');
    }

    // ---- provider review ----
    public function reviewProvider(Request $request, PujaProvider $provider)
    {
        $data = $request->validate([
            'action' => ['required', 'in:start_review,approve,needs_correction,reject,suspend,reactivate'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);

        return $this->wrap($request, fn () => ['provider' => PujaPresenter::provider(
            $this->providers->review($request->user(), $provider, $data['action'], $data['reason'] ?? null), true)],
            '/admin/puja/providers', 'provider_reviewed');
    }

    // ---- booking management ----
    public function assign(Request $request, string $uuid)
    {
        $data = $request->validate([
            'provider_id' => ['required', 'integer', 'exists:puja_providers,id'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->wrap($request, fn () => ['booking' => PujaPresenter::booking(
            $this->bookings->assign($this->booking($uuid), PujaProvider::findOrFail($data['provider_id']), $request->user(), $data['reason'] ?? null), true)],
            '/admin/puja', 'booking_assigned');
    }

    public function autoAssign(Request $request, string $uuid)
    {
        return $this->wrap($request, function () use ($uuid) {
            $booking = $this->bookings->autoAssign($this->booking($uuid));
            if (! $booking) {
                throw new PujaException('puja_no_provider_available', __('app.puja.errors.no_provider_available'));
            }

            return ['booking' => PujaPresenter::booking($booking, true)];
        }, '/admin/puja', 'booking_assigned');
    }

    public function start(Request $request, string $uuid)
    {
        return $this->wrap($request, fn () => ['booking' => PujaPresenter::booking(
            $this->bookings->start($request->user(), $this->booking($uuid), true), true)], '/admin/puja', 'booking_started');
    }

    public function cancel(Request $request, string $uuid)
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);

        return $this->wrap($request, fn () => ['booking' => PujaPresenter::booking(
            $this->bookings->cancel($request->user(), $this->booking($uuid), $data['reason'] ?? null, true), true)],
            '/admin/puja', 'booking_cancelled');
    }

    public function refund(Request $request, string $uuid)
    {
        $data = $request->validate([
            'amount_paisa' => ['required', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        return $this->wrap($request, fn () => ['booking' => PujaPresenter::booking(
            $this->bookings->adminRefund($request->user(), $this->booking($uuid), (int) $data['amount_paisa'], $data['reason'] ?? null), true)],
            '/admin/puja', 'booking_refunded');
    }

    public function resolveDispute(Request $request, string $uuid)
    {
        $data = $request->validate([
            'resolution' => ['required', 'in:release_to_provider,refund_full,refund_partial'],
            'refund_paisa' => ['nullable', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        return $this->wrap($request, fn () => ['booking' => PujaPresenter::booking(
            $this->bookings->resolveDispute($request->user(), $this->booking($uuid), $data['resolution'], $data['refund_paisa'] ?? null, $data['note'] ?? null), true)],
            '/admin/puja', 'dispute_resolved');
    }

    private function booking(string $uuid): PujaBooking
    {
        return PujaBooking::query()->with(['addons', 'events', 'evidence', 'provider.user', 'customer'])
            ->where('uuid', $uuid)->firstOrFail();
    }

    private function wrap(Request $request, callable $action, string $redirect, string $messageKey, int $status = 200)
    {
        try {
            $data = $action();
        } catch (\Throwable $e) {
            return $this->pujaFail($request, $e);
        }

        return $this->pujaOk($request, $data, $redirect, __('app.puja.messages.'.$messageKey), $status);
    }
}
