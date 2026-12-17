<?php

namespace App\Http\Controllers\Web\Puja;

use App\Http\Controllers\Concerns\PujaResponses;
use App\Http\Controllers\Controller;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Puja\Exceptions\PujaException;
use App\Modules\Puja\Models\PujaBooking;
use App\Modules\Puja\Services\PujaBookingService;
use App\Modules\Puja\Services\PujaPresenter;
use App\Modules\Puja\Services\PujaValidation;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Customer bookings: create, pay from wallet, track, cancel, confirm, dispute. */
class PujaBookingController extends Controller
{
    use PujaResponses;

    public function __construct(
        private readonly PujaBookingService $bookings,
        private readonly WalletService $wallets,
    ) {}

    public function index(Request $request): Response
    {
        $bookings = PujaBooking::query()->with(['addons', 'events'])
            ->where('customer_id', $request->user()->id)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest()->paginate(15)->withQueryString();

        return Inertia::render('Puja/Bookings/Index', [
            'bookings' => collect($bookings->items())->map(fn ($b) => PujaPresenter::booking($b))->all(),
            'pagination' => ['current_page' => $bookings->currentPage(), 'last_page' => $bookings->lastPage(), 'total' => $bookings->total()],
            'filters' => ['status' => $request->query('status')],
        ]);
    }

    public function show(Request $request, string $uuid): Response
    {
        try {
            $booking = $this->ownBooking($request, $uuid);
        } catch (PujaException) {
            abort(404);
        }
        $wallet = $this->wallets->customerWallet($request->user(), $booking->currency);

        return Inertia::render('Puja/Bookings/Show', [
            'booking' => PujaPresenter::booking($booking),
            'wallet' => ['available_paisa' => $wallet->available_paisa, 'promo_paisa' => $wallet->promo_paisa, 'reserved_paisa' => $wallet->reserved_paisa],
            'refund_percent_now' => $this->bookings->refundPercent($booking),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(PujaValidation::booking());
        try {
            $booking = $this->bookings->create($request->user(), $data);
        } catch (\Throwable $e) {
            return $this->pujaFail($request, $e);
        }

        return $this->pujaOk($request, ['booking' => PujaPresenter::booking($booking)],
            '/e-puja/bookings/'.$booking->uuid, __('app.puja.messages.booking_created'), 201);
    }

    public function pay(Request $request, string $uuid)
    {
        try {
            $booking = $this->bookings->pay($request->user(), $this->ownBooking($request, $uuid));
        } catch (\Throwable $e) {
            return $this->pujaFail($request, $e);
        }

        return $this->pujaOk($request, ['booking' => PujaPresenter::booking($booking)],
            '/e-puja/bookings/'.$booking->uuid, __('app.puja.messages.payment_held'));
    }

    public function cancel(Request $request, string $uuid)
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        try {
            $booking = $this->bookings->cancel($request->user(), $this->ownBooking($request, $uuid), $data['reason'] ?? null);
        } catch (\Throwable $e) {
            return $this->pujaFail($request, $e);
        }

        return $this->pujaOk($request, ['booking' => PujaPresenter::booking($booking)],
            '/e-puja/bookings/'.$booking->uuid, __('app.puja.messages.booking_cancelled'));
    }

    public function confirm(Request $request, string $uuid)
    {
        try {
            $booking = $this->bookings->confirm($request->user(), $this->ownBooking($request, $uuid));
        } catch (\Throwable $e) {
            return $this->pujaFail($request, $e);
        }

        return $this->pujaOk($request, ['booking' => PujaPresenter::booking($booking)],
            '/e-puja/bookings/'.$booking->uuid, __('app.puja.messages.booking_confirmed'));
    }

    public function dispute(Request $request, string $uuid)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        try {
            $booking = $this->bookings->dispute($request->user(), $this->ownBooking($request, $uuid), $data['reason']);
        } catch (\Throwable $e) {
            return $this->pujaFail($request, $e);
        }

        return $this->pujaOk($request, ['booking' => PujaPresenter::booking($booking)],
            '/e-puja/bookings/'.$booking->uuid, __('app.puja.messages.dispute_opened'));
    }

    /** IDOR-safe lookup: other customers' bookings are indistinguishable from missing. */
    private function ownBooking(Request $request, string $uuid): PujaBooking
    {
        return PujaBooking::query()->with(['addons', 'events', 'evidence', 'provider.user'])
            ->where('uuid', $uuid)->where('customer_id', $request->user()->id)
            ->firstOr(fn () => throw new PujaException('puja_booking_not_found', __('app.puja.errors.booking_not_found'), 404));
    }
}
