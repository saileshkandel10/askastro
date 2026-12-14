<?php

namespace App\Http\Controllers\Web\Astrologer;

use App\Http\Controllers\Controller;
use App\Modules\Astrologers\Services\AstrologerPresenter;
use App\Modules\Astrologers\Services\AstrologerProfileService;
use App\Modules\Astrologers\Services\ReservationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Approved-astrologer tools: dashboard, availability, pricing,
 * consultation history (reservations), reviews, notifications, presence.
 * Applicants without approval are routed to the application view.
 */
class AreaController extends Controller
{
    public function __construct(
        private readonly AstrologerProfileService $profiles,
        private readonly AstrologerPresenter $presenter,
        private readonly ReservationService $reservations,
    ) {}

    private function approvedProfile(Request $request)
    {
        $profile = $this->profiles->draftFor($request->user());
        abort_unless($request->user()->hasRole('astrologer') && $profile->status === 'approved', 403);

        return $profile;
    }

    public function dashboard(Request $request): Response
    {
        $user = $request->user();
        $profile = $this->profiles->draftFor($user);
        $this->profiles->refreshCompletion($profile);
        $isApproved = $user->hasRole('astrologer') && $profile->status === 'approved';

        return Inertia::render('Astrologer/Dashboard', [
            'profile' => [
                'name' => $user->name, 'email' => $user->email, 'locale' => $user->locale,
                'roles' => $user->roleSlugs(), 'member_since' => $user->created_at?->toDateString(),
            ],
            'astrologer' => $this->presenter->own($profile),
            'is_approved' => $isApproved,
            'stats' => $isApproved ? [
                'upcoming_reservations' => $profile->reservations()
                    ->where('status', 'confirmed')->where('starts_at', '>', now())->count(),
                'reviews' => $profile->rating_count,
                'rating_average' => (float) $profile->rating_average,
                'unread_notifications' => $user->unreadNotifications()->count(),
            ] : null,
        ]);
    }

    public function availability(Request $request): Response
    {
        $profile = $this->approvedProfile($request);

        return Inertia::render('Astrologer/Availability', [
            'astrologer' => $this->presenter->own($profile),
            'timezones' => ApplicationController::timezones(),
        ]);
    }

    public function updateAvailability(Request $request): RedirectResponse
    {
        $profile = $this->approvedProfile($request);
        $data = $request->validate([
            'timezone' => ['sometimes', 'timezone'],
            'schedule' => ['sometimes', 'array'],
            'schedule.slot_duration_minutes' => ['sometimes', 'integer', 'in:15,20,30,45,60,90'],
            'schedule.buffer_minutes' => ['sometimes', 'integer', 'min:0', 'max:120'],
            'schedule.minimum_notice_minutes' => ['sometimes', 'integer', 'min:0', 'max:10080'],
            'schedule.max_advance_days' => ['sometimes', 'integer', 'min:1', 'max:90'],
            'windows' => ['sometimes', 'array', 'max:100'],
            'windows.*.weekday' => ['required_with:windows', 'integer', 'min:0', 'max:6'],
            'windows.*.start_time' => ['required_with:windows', 'date_format:H:i'],
            'windows.*.end_time' => ['required_with:windows', 'date_format:H:i'],
            'windows.*.is_break' => ['sometimes', 'boolean'],
            'exceptions' => ['sometimes', 'array', 'max:100'],
            'exceptions.*.date' => ['required_with:exceptions', 'date'],
            'exceptions.*.type' => ['required_with:exceptions', 'in:holiday,custom,break'],
            'exceptions.*.start_time' => ['nullable', 'date_format:H:i'],
            'exceptions.*.end_time' => ['nullable', 'date_format:H:i'],
            'exceptions.*.reason' => ['nullable', 'string', 'max:255'],
        ]);
        if (! empty($data['timezone'])) {
            $profile->forceFill(['timezone' => $data['timezone']])->save();
        }
        if (isset($data['schedule'])) {
            $profile->schedule()->updateOrCreate([], $data['schedule']);
        }
        if (array_key_exists('windows', $data)) {
            $profile->availability()->delete();
            foreach ($data['windows'] ?? [] as $window) {
                $profile->availability()->create([
                    'weekday' => $window['weekday'],
                    'start_time' => $window['start_time'],
                    'end_time' => $window['end_time'],
                    'timezone' => $profile->timezone,
                    'is_break' => $window['is_break'] ?? false,
                ]);
            }
        }
        if (array_key_exists('exceptions', $data)) {
            $profile->exceptions()->delete();
            foreach ($data['exceptions'] ?? [] as $exception) {
                $profile->exceptions()->create([
                    'date' => $exception['date'], 'type' => $exception['type'],
                    'start_time' => $exception['start_time'] ?? null,
                    'end_time' => $exception['end_time'] ?? null,
                    'timezone' => $profile->timezone,
                    'reason' => $exception['reason'] ?? null,
                ]);
            }
        }

        return back()->with('success', __('app.astrologer.saved'));
    }

    public function pricing(Request $request): Response
    {
        $profile = $this->approvedProfile($request);

        return Inertia::render('Astrologer/Pricing', [
            'astrologer' => $this->presenter->own($profile),
        ]);
    }

    public function updatePricing(Request $request): RedirectResponse
    {
        $profile = $this->approvedProfile($request);
        $data = $request->validate([
            'pricing' => ['required', 'array'],
            'pricing.*.service' => ['required', 'in:chat,audio,video'],
            'pricing.*.rate_paisa' => ['required', 'integer', 'min:0'],
            'pricing.*.is_active' => ['sometimes', 'boolean'],
        ]);
        $this->profiles->updateProfile($profile, ['pricing' => $data['pricing']]);

        return back()->with('success', __('app.astrologer.saved'));
    }

    public function setOnlineStatus(Request $request): RedirectResponse
    {
        $profile = $this->approvedProfile($request);
        $data = $request->validate(['online_status' => ['required', 'in:online,busy,offline']]);
        $this->profiles->setOnlineStatus($profile, $data['online_status']);

        return back()->with('success', __('app.astrologer.saved'));
    }

    public function history(Request $request): Response
    {
        $profile = $this->approvedProfile($request);
        $reservations = $profile->reservations()->with(['customer', 'pricingSnapshot'])
            ->orderByDesc('starts_at')->paginate(15);

        return Inertia::render('Astrologer/History', [
            'reservations' => collect($reservations->items())->map(fn ($r) => [
                'id' => $r->id, 'service' => $r->service, 'status' => $r->status,
                'customer_name' => $r->customer?->name,
                'starts_at' => $r->starts_at->setTimezone($profile->timezone)->format('Y-m-d H:i'),
                'ends_at' => $r->ends_at->setTimezone($profile->timezone)->format('Y-m-d H:i'),
                'timezone' => $profile->timezone,
                'rate_paisa' => $r->pricingSnapshot?->rate_paisa,
            ])->all(),
            'pagination' => [
                'current_page' => $reservations->currentPage(), 'last_page' => $reservations->lastPage(),
                'total' => $reservations->total(), 'links' => $reservations->linkCollection()->all(),
            ],
        ]);
    }

    public function cancelReservation(Request $request, int $reservation): RedirectResponse
    {
        $profile = $this->approvedProfile($request);
        $model = $profile->reservations()->findOrFail($reservation);
        $this->reservations->cancel($request->user(), $model);

        return back()->with('success', __('app.astrologer.saved'));
    }

    public function reviews(Request $request): Response
    {
        $profile = $this->approvedProfile($request);
        $reviews = $profile->reviews()->where('status', 'published')->with('customer')
            ->latest()->paginate(15);

        return Inertia::render('Astrologer/Reviews', [
            'astrologer' => $this->presenter->card($profile),
            'reviews' => collect($reviews->items())->map(fn ($r) => [
                'id' => $r->id, 'rating' => $r->rating, 'title' => $r->title, 'body' => $r->body,
                'customer_name' => $r->customer?->name, 'created_at' => $r->created_at?->toDateString(),
            ])->all(),
            'pagination' => [
                'current_page' => $reviews->currentPage(), 'last_page' => $reviews->lastPage(),
                'total' => $reviews->total(), 'links' => $reviews->linkCollection()->all(),
            ],
        ]);
    }

    public function notifications(Request $request): Response
    {
        $notifications = $request->user()->notifications()->paginate(20);

        return Inertia::render('Astrologer/Notifications', [
            'notifications' => collect($notifications->items())->map(fn ($n) => [
                'id' => $n->id, 'data' => $n->data, 'read_at' => $n->read_at?->toIso8601String(),
                'created_at' => $n->created_at?->toIso8601String(),
            ])->all(),
            'pagination' => [
                'current_page' => $notifications->currentPage(), 'last_page' => $notifications->lastPage(),
                'total' => $notifications->total(), 'links' => $notifications->linkCollection()->all(),
            ],
        ]);
    }

    public function markNotificationsRead(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return back()->with('success', __('app.astrologer.saved'));
    }
}
