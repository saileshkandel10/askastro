<?php

namespace App\Http\Controllers\Web\Puja;

use App\Http\Controllers\Concerns\PujaResponses;
use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Finance\Models\AstrologerEarning;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Puja\Exceptions\PujaException;
use App\Modules\Puja\Models\PujaBooking;
use App\Modules\Puja\Models\PujaProviderDocument;
use App\Modules\Puja\Models\PujaService;
use App\Modules\Puja\Services\PujaBookingService;
use App\Modules\Puja\Services\PujaPresenter;
use App\Modules\Puja\Services\PujaProviderService;
use App\Modules\Puja\Services\PujaValidation;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/** Provider application + dashboard (assigned bookings, availability, earnings). */
class PujaProviderController extends Controller
{
    use PujaResponses;

    public function __construct(
        private readonly PujaProviderService $providers,
        private readonly PujaBookingService $bookings,
        private readonly WalletService $wallets,
        private readonly SettingsService $settings,
        private readonly AuditLogger $audit,
    ) {}

    public function apply(Request $request): Response
    {
        $provider = $this->providers->forUser($request->user())->load(['documents', 'services']);

        return Inertia::render('Puja/Apply', [
            'provider' => PujaPresenter::provider($provider),
            'services' => PujaService::query()->where('is_active', true)->orderBy('sort_order')->get()
                ->map(fn ($s) => ['id' => $s->id, 'name' => $s->localizedName()])->all(),
            'terms_version' => (string) $this->settings->get('puja.terms_version', '1.0'),
            'terms_text' => (string) $this->settings->get('puja.terms_text', ''),
        ]);
    }

    public function updateApplication(Request $request)
    {
        $data = $request->validate(PujaValidation::application());
        try {
            $provider = $this->providers->updateApplication($request->user(), $data);
        } catch (\Throwable $e) {
            return $this->pujaFail($request, $e);
        }

        return $this->pujaOk($request, ['provider' => PujaPresenter::provider($provider)],
            '/e-puja/provider/apply', __('app.puja.messages.application_saved'));
    }

    public function submitApplication(Request $request)
    {
        try {
            $provider = $this->providers->submit($request->user());
        } catch (\Throwable $e) {
            return $this->pujaFail($request, $e);
        }

        return $this->pujaOk($request, ['provider' => PujaPresenter::provider($provider)],
            '/e-puja/provider/apply', __('app.puja.messages.application_submitted'));
    }

    public function storeDocument(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', 'in:identity,certificate,other'],
            'document' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
        ]);
        try {
            $document = $this->providers->storeDocument($request->user(), $request->file('document'), $data['type']);
        } catch (\Throwable $e) {
            return $this->pujaFail($request, $e);
        }

        return $this->pujaOk($request, ['document' => ['id' => $document->id, 'type' => $document->type, 'original_name' => $document->original_name]],
            '/e-puja/provider/apply', __('app.puja.messages.document_uploaded'), 201);
    }

    public function destroyDocument(Request $request, PujaProviderDocument $document)
    {
        try {
            $this->providers->deleteDocument($request->user(), $document);
        } catch (\Throwable $e) {
            return $this->pujaFail($request, $e);
        }

        return $this->pujaOk($request, null, '/e-puja/provider/apply', __('app.puja.messages.document_deleted'));
    }

    /** Private KYC download: owner or puja.providers.view staff (audit-logged). */
    public function downloadDocument(Request $request, PujaProviderDocument $document)
    {
        $document->loadMissing('provider');
        $user = $request->user();
        $isOwner = $document->provider?->user_id === $user->id;
        if (! $isOwner && ! $user->hasPermission('puja.providers.view')) {
            abort(403);
        }
        if (! $isOwner) {
            $this->audit->log('puja.kyc_document_viewed', $document->provider, ['document_id' => $document->id], actor: $user);
        }
        abort_unless(Storage::disk($document->disk)->exists($document->path), 404);

        return Storage::disk($document->disk)->download($document->path, $document->original_name ?: 'document');
    }

    public function dashboard(Request $request): Response
    {
        $provider = $this->providers->forUser($request->user())->load(['documents', 'services']);
        $bookings = $provider->isApproved()
            ? PujaBooking::query()->with(['addons', 'events', 'evidence'])
                ->where('provider_id', $provider->id)->orderBy('scheduled_start_at')->paginate(20)
            : null;
        $wallet = $this->wallets->earningsWallet($request->user());
        $earnings = AstrologerEarning::query()->where('wallet_id', $wallet->id)
            ->where('service', 'e_puja')->latest()->limit(20)->get();

        return Inertia::render('Puja/Provider/Dashboard', [
            'provider' => PujaPresenter::provider($provider),
            'bookings' => $bookings ? collect($bookings->items())->map(fn ($b) => PujaPresenter::booking($b))->all() : [],
            'wallet' => ['available_paisa' => $wallet->available_paisa, 'pending_paisa' => $wallet->pending_paisa],
            'earnings' => $earnings->map(fn ($e) => [
                'id' => $e->id, 'gross_paisa' => $e->gross_paisa, 'commission_paisa' => $e->commission_paisa,
                'net_paisa' => $e->net_paisa, 'status' => $e->status,
                'available_at' => $e->available_at?->toIso8601String(), 'created_at' => $e->created_at?->toIso8601String(),
            ])->all(),
            'services' => PujaService::query()->where('is_active', true)->orderBy('sort_order')->get()
                ->map(fn ($s) => ['id' => $s->id, 'name' => $s->localizedName()])->all(),
        ]);
    }

    public function updateAvailability(Request $request)
    {
        $data = $request->validate(PujaValidation::application());
        try {
            $provider = $this->providers->updateAvailability($request->user(), $data);
        } catch (\Throwable $e) {
            return $this->pujaFail($request, $e);
        }

        return $this->pujaOk($request, ['provider' => PujaPresenter::provider($provider)],
            '/e-puja/provider', __('app.puja.messages.availability_saved'));
    }

    public function accept(Request $request, string $uuid)
    {
        return $this->providerAction($request, $uuid, fn ($b) => $this->bookings->accept($request->user(), $b), 'booking_scheduled');
    }

    public function decline(Request $request, string $uuid)
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);

        return $this->providerAction($request, $uuid, fn ($b) => $this->bookings->decline($request->user(), $b, $data['reason'] ?? null), 'booking_declined');
    }

    public function start(Request $request, string $uuid)
    {
        return $this->providerAction($request, $uuid, fn ($b) => $this->bookings->start($request->user(), $b), 'booking_started');
    }

    public function storeEvidence(Request $request, string $uuid)
    {
        $data = $request->validate([
            'type' => ['required', 'in:photo,video,video_link,note'],
            'file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,mp4,webm', 'max:51200'],
            'url' => ['nullable', 'url', 'max:1000'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        try {
            $booking = $this->assignedBooking($request, $uuid);
            $this->bookings->assertProvider($request->user(), $booking);
            if (! in_array($booking->status, ['SCHEDULED', 'IN_PROGRESS', 'COMPLETED'], true)) {
                throw new PujaException('puja_invalid_transition', __('app.puja.errors.invalid_transition'));
            }
            $path = null;
            $disk = null;
            if ($request->hasFile('file')) {
                $disk = 'local';
                $path = $request->file('file')->store('puja/evidence/'.$booking->id, 'local');
            }
            if (! $path && empty($data['url']) && empty($data['note'])) {
                throw new PujaException('puja_evidence_required', __('app.puja.errors.evidence_required'));
            }
            $evidence = $booking->evidence()->create([
                'provider_id' => $booking->provider_id, 'type' => $data['type'],
                'disk' => $disk, 'path' => $path, 'url' => $data['url'] ?? null, 'note' => $data['note'] ?? null,
            ]);
        } catch (\Throwable $e) {
            return $this->pujaFail($request, $e);
        }

        return $this->pujaOk($request, ['evidence' => ['id' => $evidence->id, 'type' => $evidence->type]],
            '/e-puja/provider', __('app.puja.messages.evidence_uploaded'), 201);
    }

    /** Evidence file download for the booking's customer, provider or staff. */
    public function downloadEvidence(Request $request, string $uuid, int $evidence)
    {
        $booking = PujaBooking::query()->with('provider')->where('uuid', $uuid)->firstOrFail();
        $user = $request->user();
        $allowed = $booking->customer_id === $user->id
            || $booking->provider?->user_id === $user->id
            || $user->hasPermission('puja.bookings.view');
        abort_unless($allowed, 403);
        $row = $booking->evidence()->whereKey($evidence)->firstOrFail();
        abort_unless($row->path && Storage::disk($row->disk ?: 'local')->exists($row->path), 404);

        return Storage::disk($row->disk ?: 'local')->download($row->path);
    }

    public function complete(Request $request, string $uuid)
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:2000']]);

        return $this->providerAction($request, $uuid, function ($b) use ($request, $data) {
            if (! empty($data['note']) && $b->evidence()->count() === 0) {
                $b->evidence()->create(['provider_id' => $b->provider_id, 'type' => 'note', 'note' => $data['note']]);
            }

            return $this->bookings->complete($request->user(), $b);
        }, 'booking_completed');
    }

    private function providerAction(Request $request, string $uuid, callable $action, string $messageKey)
    {
        try {
            $booking = $action($this->assignedBooking($request, $uuid));
        } catch (\Throwable $e) {
            return $this->pujaFail($request, $e);
        }

        return $this->pujaOk($request, ['booking' => PujaPresenter::booking($booking)],
            '/e-puja/provider', __('app.puja.messages.'.$messageKey));
    }

    private function assignedBooking(Request $request, string $uuid): PujaBooking
    {
        $provider = $this->providers->forUser($request->user());

        return PujaBooking::query()->with(['addons', 'events', 'evidence', 'provider.user'])
            ->where('uuid', $uuid)->where('provider_id', $provider->id)
            ->firstOr(fn () => throw new PujaException('puja_booking_not_found', __('app.puja.errors.booking_not_found'), 404));
    }
}
