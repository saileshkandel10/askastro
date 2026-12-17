<?php

namespace App\Http\Controllers\Api\V1\Puja;

use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Finance\Models\AstrologerEarning;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Puja\Exceptions\PujaException;
use App\Modules\Puja\Models\PujaBooking;
use App\Modules\Puja\Models\PujaCategory;
use App\Modules\Puja\Models\PujaProviderDocument;
use App\Modules\Puja\Services\PujaBookingService;
use App\Modules\Puja\Services\PujaCatalogService;
use App\Modules\Puja\Services\PujaPresenter;
use App\Modules\Puja\Services\PujaProviderService;
use App\Modules\Puja\Services\PujaValidation;
use Illuminate\Http\Request;

/** API v1 parity for e-Puja catalog, bookings and provider area. */
class PujaApiController extends ApiController
{
    public function __construct(
        private readonly PujaCatalogService $catalog,
        private readonly PujaBookingService $bookings,
        private readonly PujaProviderService $providers,
        private readonly WalletService $wallets,
    ) {}

    public function categories()
    {
        return $this->success(['categories' => PujaCategory::query()->where('is_active', true)
            ->orderBy('sort_order')->get()->map(fn ($c) => PujaPresenter::category($c))->all()]);
    }

    public function services(Request $request)
    {
        $page = $this->catalog->discover($request->only(['search', 'category', 'mode', 'region', 'max_price_paisa', 'sort']), $this->perPage($request));

        return $this->success([
            'services' => collect($page->items())->map(fn ($s) => PujaPresenter::service($s))->all(),
            'pagination' => $this->pagination($page),
        ]);
    }

    public function service(string $slug)
    {
        return $this->success(['service' => PujaPresenter::service($this->catalog->publicService($slug))]);
    }

    public function myBookings(Request $request)
    {
        $page = PujaBooking::query()->with(['addons', 'events'])
            ->where('customer_id', $request->user()->id)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest()->paginate($this->perPage($request));

        return $this->success([
            'bookings' => collect($page->items())->map(fn ($b) => PujaPresenter::booking($b))->all(),
            'pagination' => $this->pagination($page),
        ]);
    }

    public function showBooking(Request $request, string $uuid)
    {
        return $this->success(['booking' => PujaPresenter::booking($this->ownBooking($request, $uuid))]);
    }

    public function storeBooking(Request $request)
    {
        $data = $request->validate(PujaValidation::booking());
        $booking = $this->bookings->create($request->user(), $data);

        return $this->success(['booking' => PujaPresenter::booking($booking)], __('app.puja.messages.booking_created'), 201);
    }

    public function payBooking(Request $request, string $uuid)
    {
        $booking = $this->bookings->pay($request->user(), $this->ownBooking($request, $uuid));

        return $this->success(['booking' => PujaPresenter::booking($booking)], __('app.puja.messages.payment_held'));
    }

    public function cancelBooking(Request $request, string $uuid)
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        $booking = $this->bookings->cancel($request->user(), $this->ownBooking($request, $uuid), $data['reason'] ?? null);

        return $this->success(['booking' => PujaPresenter::booking($booking)], __('app.puja.messages.booking_cancelled'));
    }

    public function confirmBooking(Request $request, string $uuid)
    {
        $booking = $this->bookings->confirm($request->user(), $this->ownBooking($request, $uuid));

        return $this->success(['booking' => PujaPresenter::booking($booking)], __('app.puja.messages.booking_confirmed'));
    }

    public function disputeBooking(Request $request, string $uuid)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $booking = $this->bookings->dispute($request->user(), $this->ownBooking($request, $uuid), $data['reason']);

        return $this->success(['booking' => PujaPresenter::booking($booking)], __('app.puja.messages.dispute_opened'));
    }

    // ---- provider application / dashboard ----
    public function application(Request $request)
    {
        $provider = $this->providers->forUser($request->user())->load(['documents', 'services']);

        return $this->success(['provider' => PujaPresenter::provider($provider)]);
    }

    public function updateApplication(Request $request)
    {
        $data = $request->validate(PujaValidation::application());

        return $this->success(['provider' => PujaPresenter::provider($this->providers->updateApplication($request->user(), $data))],
            __('app.puja.messages.application_saved'));
    }

    public function submitApplication(Request $request)
    {
        return $this->success(['provider' => PujaPresenter::provider($this->providers->submit($request->user()))],
            __('app.puja.messages.application_submitted'));
    }

    public function storeDocument(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', 'in:identity,certificate,other'],
            'document' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
        ]);
        $document = $this->providers->storeDocument($request->user(), $request->file('document'), $data['type']);

        return $this->success(['document' => ['id' => $document->id, 'type' => $document->type, 'original_name' => $document->original_name]],
            __('app.puja.messages.document_uploaded'), 201);
    }

    public function destroyDocument(Request $request, PujaProviderDocument $document)
    {
        $this->providers->deleteDocument($request->user(), $document);

        return $this->success(null, __('app.puja.messages.document_deleted'));
    }

    public function providerDashboard(Request $request)
    {
        $provider = $this->providers->forUser($request->user())->load(['documents', 'services']);
        $bookings = $provider->isApproved()
            ? PujaBooking::query()->with(['addons', 'events', 'evidence'])
                ->where('provider_id', $provider->id)->orderBy('scheduled_start_at')->paginate($this->perPage($request))
            : null;
        $wallet = $this->wallets->earningsWallet($request->user());

        return $this->success([
            'provider' => PujaPresenter::provider($provider),
            'bookings' => $bookings ? collect($bookings->items())->map(fn ($b) => PujaPresenter::booking($b))->all() : [],
            'pagination' => $bookings ? $this->pagination($bookings) : null,
            'wallet' => ['available_paisa' => $wallet->available_paisa, 'pending_paisa' => $wallet->pending_paisa],
            'earnings' => AstrologerEarning::query()->where('wallet_id', $wallet->id)->where('service', 'e_puja')
                ->latest()->limit(20)->get()->map(fn ($e) => [
                    'id' => $e->id, 'gross_paisa' => $e->gross_paisa, 'commission_paisa' => $e->commission_paisa,
                    'net_paisa' => $e->net_paisa, 'status' => $e->status,
                    'available_at' => $e->available_at?->toIso8601String(),
                ])->all(),
        ]);
    }

    public function updateAvailability(Request $request)
    {
        $data = $request->validate(PujaValidation::application());

        return $this->success(['provider' => PujaPresenter::provider($this->providers->updateAvailability($request->user(), $data))],
            __('app.puja.messages.availability_saved'));
    }

    public function acceptBooking(Request $request, string $uuid)
    {
        return $this->success(['booking' => PujaPresenter::booking($this->bookings->accept($request->user(), $this->assignedBooking($request, $uuid)))]);
    }

    public function declineBooking(Request $request, string $uuid)
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);

        return $this->success(['booking' => PujaPresenter::booking($this->bookings->decline($request->user(), $this->assignedBooking($request, $uuid), $data['reason'] ?? null))]);
    }

    public function startBooking(Request $request, string $uuid)
    {
        return $this->success(['booking' => PujaPresenter::booking($this->bookings->start($request->user(), $this->assignedBooking($request, $uuid)))]);
    }

    public function storeEvidence(Request $request, string $uuid)
    {
        $data = $request->validate([
            'type' => ['required', 'in:photo,video,video_link,note'],
            'file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,mp4,webm', 'max:51200'],
            'url' => ['nullable', 'url', 'max:1000'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $booking = $this->assignedBooking($request, $uuid);
        $this->bookings->assertProvider($request->user(), $booking);
        if (! in_array($booking->status, ['SCHEDULED', 'IN_PROGRESS', 'COMPLETED'], true)) {
            throw new PujaException('puja_invalid_transition', __('app.puja.errors.invalid_transition'));
        }
        $path = $request->hasFile('file') ? $request->file('file')->store('puja/evidence/'.$booking->id, 'local') : null;
        if (! $path && empty($data['url']) && empty($data['note'])) {
            throw new PujaException('puja_evidence_required', __('app.puja.errors.evidence_required'));
        }
        $evidence = $booking->evidence()->create([
            'provider_id' => $booking->provider_id, 'type' => $data['type'],
            'disk' => $path ? 'local' : null, 'path' => $path,
            'url' => $data['url'] ?? null, 'note' => $data['note'] ?? null,
        ]);

        return $this->success(['evidence' => ['id' => $evidence->id, 'type' => $evidence->type]],
            __('app.puja.messages.evidence_uploaded'), 201);
    }

    public function completeBooking(Request $request, string $uuid)
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:2000']]);
        $booking = $this->assignedBooking($request, $uuid);
        if (! empty($data['note']) && $booking->evidence()->count() === 0) {
            $booking->evidence()->create(['provider_id' => $booking->provider_id, 'type' => 'note', 'note' => $data['note']]);
        }

        return $this->success(['booking' => PujaPresenter::booking($this->bookings->complete($request->user(), $booking))]);
    }

    private function ownBooking(Request $request, string $uuid): PujaBooking
    {
        return PujaBooking::query()->with(['addons', 'events', 'evidence', 'provider.user'])
            ->where('uuid', $uuid)->where('customer_id', $request->user()->id)
            ->firstOr(fn () => throw new PujaException('puja_booking_not_found', __('app.puja.errors.booking_not_found'), 404));
    }

    private function assignedBooking(Request $request, string $uuid): PujaBooking
    {
        $provider = $this->providers->forUser($request->user());

        return PujaBooking::query()->with(['addons', 'events', 'evidence', 'provider.user'])
            ->where('uuid', $uuid)->where('provider_id', $provider->id)
            ->firstOr(fn () => throw new PujaException('puja_booking_not_found', __('app.puja.errors.booking_not_found'), 404));
    }
}
