<?php

namespace App\Http\Controllers\Api\V1\Puja;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\Web\Puja\AdminPujaController;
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

/** API v1 admin parity for e-Puja. */
class AdminPujaApiController extends ApiController
{
    public function __construct(
        private readonly PujaCatalogService $catalog,
        private readonly PujaProviderService $providers,
        private readonly PujaBookingService $bookings,
    ) {}

    public function reports()
    {
        return $this->success(['reports' => AdminPujaController::reports()]);
    }

    public function bookings(Request $request)
    {
        $page = PujaBooking::query()->with(['addons', 'events', 'evidence', 'provider.user', 'customer'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('search'), fn ($q, $s) => $q->where('reference', 'like', '%'.$s.'%'))
            ->latest()->paginate($this->perPage($request));

        return $this->success([
            'bookings' => collect($page->items())->map(fn ($b) => PujaPresenter::booking($b, true))->all(),
            'pagination' => $this->pagination($page),
        ]);
    }

    public function catalog()
    {
        return $this->success([
            'categories' => PujaCategory::query()->orderBy('sort_order')->get()->map(fn ($c) => PujaPresenter::category($c, true))->all(),
            'services' => PujaService::query()->with(['category', 'packages', 'addons'])->orderBy('sort_order')->get()
                ->map(fn ($s) => PujaPresenter::service($s, true))->all(),
        ]);
    }

    public function providers(Request $request)
    {
        $page = PujaProvider::query()->with(['user', 'documents', 'services'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest()->paginate($this->perPage($request));

        return $this->success([
            'providers' => collect($page->items())->map(fn ($p) => PujaPresenter::provider($p, true))->all(),
            'pagination' => $this->pagination($page),
        ]);
    }

    public function storeCategory(Request $request)
    {
        $data = $request->validate(PujaValidation::category());

        return $this->success(['category' => PujaPresenter::category($this->catalog->saveCategory($data, null, $request->user()), true)], null, 201);
    }

    public function updateCategory(Request $request, PujaCategory $category)
    {
        $data = $request->validate(PujaValidation::category());

        return $this->success(['category' => PujaPresenter::category($this->catalog->saveCategory($data, $category, $request->user()), true)]);
    }

    public function destroyCategory(Request $request, PujaCategory $category)
    {
        $this->catalog->deleteCategory($category, $request->user());

        return $this->success(null, __('app.puja.messages.category_deleted'));
    }

    public function storeService(Request $request)
    {
        $data = $request->validate(PujaValidation::service());

        return $this->success(['service' => PujaPresenter::service($this->catalog->saveService($data, null, $request->user()), true)], null, 201);
    }

    public function updateService(Request $request, PujaService $service)
    {
        $data = $request->validate(PujaValidation::service());

        return $this->success(['service' => PujaPresenter::service($this->catalog->saveService($data, $service, $request->user()), true)]);
    }

    public function destroyService(Request $request, PujaService $service)
    {
        $this->catalog->deleteService($service, $request->user());

        return $this->success(null, __('app.puja.messages.service_deleted'));
    }

    public function storePackage(Request $request, PujaService $service)
    {
        $data = $request->validate(PujaValidation::package());

        return $this->success(['package' => PujaPresenter::package($this->catalog->savePackage($service, $data, null, $request->user()), true)], null, 201);
    }

    public function updatePackage(Request $request, PujaPackage $package)
    {
        $data = $request->validate(PujaValidation::package());

        return $this->success(['package' => PujaPresenter::package($this->catalog->savePackage($package->service, $data, $package, $request->user()), true)]);
    }

    public function destroyPackage(Request $request, PujaPackage $package)
    {
        $this->catalog->deletePackage($package, $request->user());

        return $this->success(null, __('app.puja.messages.package_deleted'));
    }

    public function storeAddon(Request $request, PujaService $service)
    {
        $data = $request->validate(PujaValidation::addon());

        return $this->success(['addon' => PujaPresenter::addon($this->catalog->saveAddon($service, $data, null, $request->user()), true)], null, 201);
    }

    public function updateAddon(Request $request, PujaAddon $addon)
    {
        $data = $request->validate(PujaValidation::addon());

        return $this->success(['addon' => PujaPresenter::addon($this->catalog->saveAddon($addon->service, $data, $addon, $request->user()), true)]);
    }

    public function destroyAddon(Request $request, PujaAddon $addon)
    {
        $this->catalog->deleteAddon($addon, $request->user());

        return $this->success(null, __('app.puja.messages.addon_deleted'));
    }

    public function reviewProvider(Request $request, PujaProvider $provider)
    {
        $data = $request->validate([
            'action' => ['required', 'in:start_review,approve,needs_correction,reject,suspend,reactivate'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);

        return $this->success(['provider' => PujaPresenter::provider(
            $this->providers->review($request->user(), $provider, $data['action'], $data['reason'] ?? null), true)]);
    }

    public function assign(Request $request, string $uuid)
    {
        $data = $request->validate([
            'provider_id' => ['required', 'integer', 'exists:puja_providers,id'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->success(['booking' => PujaPresenter::booking(
            $this->bookings->assign($this->booking($uuid), PujaProvider::findOrFail($data['provider_id']), $request->user(), $data['reason'] ?? null), true)]);
    }

    public function autoAssign(Request $request, string $uuid)
    {
        $booking = $this->bookings->autoAssign($this->booking($uuid));
        if (! $booking) {
            throw new PujaException('puja_no_provider_available', __('app.puja.errors.no_provider_available'));
        }

        return $this->success(['booking' => PujaPresenter::booking($booking, true)]);
    }

    public function start(Request $request, string $uuid)
    {
        return $this->success(['booking' => PujaPresenter::booking($this->bookings->start($request->user(), $this->booking($uuid), true), true)]);
    }

    public function cancel(Request $request, string $uuid)
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);

        return $this->success(['booking' => PujaPresenter::booking(
            $this->bookings->cancel($request->user(), $this->booking($uuid), $data['reason'] ?? null, true), true)]);
    }

    public function refund(Request $request, string $uuid)
    {
        $data = $request->validate([
            'amount_paisa' => ['required', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        return $this->success(['booking' => PujaPresenter::booking(
            $this->bookings->adminRefund($request->user(), $this->booking($uuid), (int) $data['amount_paisa'], $data['reason'] ?? null), true)]);
    }

    public function resolveDispute(Request $request, string $uuid)
    {
        $data = $request->validate([
            'resolution' => ['required', 'in:release_to_provider,refund_full,refund_partial'],
            'refund_paisa' => ['nullable', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        return $this->success(['booking' => PujaPresenter::booking(
            $this->bookings->resolveDispute($request->user(), $this->booking($uuid), $data['resolution'], $data['refund_paisa'] ?? null, $data['note'] ?? null), true)]);
    }

    private function booking(string $uuid): PujaBooking
    {
        return PujaBooking::query()->with(['addons', 'events', 'evidence', 'provider.user', 'customer'])
            ->where('uuid', $uuid)->firstOrFail();
    }
}
