<?php

namespace App\Http\Controllers\Web\Consultations;

use App\Http\Controllers\Concerns\HandlesConsultations;
use App\Http\Controllers\Concerns\RespondsToConsultationActions;
use App\Http\Controllers\Controller;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Consultations\Models\ConsultationSession;
use App\Modules\Consultations\Services\ChatService;
use App\Modules\Consultations\Services\ConsultationPresenter;
use App\Modules\Consultations\Services\ConsultationService;
use App\Modules\Consultations\Services\ReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Customer + astrologer consultation pages and lifecycle actions.
 * Inertia components (built in part C): Consultations/Index,
 * Consultations/Show (workspace), Astrologer/Consultations/Index.
 */
class ConsultationController extends Controller
{
    use HandlesConsultations, RespondsToConsultationActions;

    public function __construct(
        private readonly ConsultationService $consultations,
        private readonly ConsultationPresenter $presenter,
        private readonly ChatService $chat,
        private readonly ReviewService $reviews,
    ) {}

    /** Customer history + upcoming. Props: consultations[], pagination, filters{state}. */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $paginator = ConsultationSession::query()
            ->with(['request', 'customer', 'astrologerProfile.user', 'participants', 'summary', 'review', 'disputes'])
            ->where('customer_id', $user->id)
            ->when($request->query('state'), fn ($q, $s) => $q->where('state', $s))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Consultations/Index', [
            'consultations' => collect($paginator->items())
                ->map(fn ($s) => $this->presenter->listItem($s, $user))->all(),
            'pagination' => $this->pagination($paginator),
            'filters' => ['state' => $request->query('state')],
        ]);
    }

    /**
     * Astrologer incoming + history.
     * Props: incoming[] (state=requested, newest first), consultations[],
     * pagination, filters{state}, earnings_estimate_paisa (sum of net on
     * the current page is NOT used — this is all-time captured net).
     */
    public function astrologerIndex(Request $request): Response
    {
        $user = $request->user();
        $profile = AstrologerProfile::query()->where('user_id', $user->id)->first();
        abort_if($profile === null, 403);

        $base = ConsultationSession::query()
            ->with(['request', 'customer', 'astrologerProfile.user', 'participants', 'summary', 'review', 'disputes'])
            ->where('astrologer_profile_id', $profile->id);

        $incoming = (clone $base)->where('state', ConsultationSession::REQUESTED)
            ->latest('id')->limit(20)->get();
        $paginator = (clone $base)
            ->when($request->query('state'), fn ($q, $s) => $q->where('state', $s))
            ->latest('id')->paginate(15)->withQueryString();

        return Inertia::render('Astrologer/Consultations/Index', [
            'incoming' => $incoming->map(fn ($s) => $this->presenter->listItem($s, $user))->all(),
            'consultations' => collect($paginator->items())
                ->map(fn ($s) => $this->presenter->listItem($s, $user))->all(),
            'pagination' => $this->pagination($paginator),
            'filters' => ['state' => $request->query('state')],
            'earnings_estimate_paisa' => (int) ConsultationSession::query()
                ->where('astrologer_profile_id', $profile->id)
                ->whereIn('state', [ConsultationSession::COMPLETED, ConsultationSession::DISPUTED])
                ->sum('net_paisa'),
        ]);
    }

    /**
     * Create instant/scheduled/free-intro by payload (see
     * HandlesConsultations). Inertia: redirect to the workspace.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        return $this->consultationAction(
            $request,
            fn () => $this->presenter->detail(
                $this->createConsultation($request, $this->consultations),
                $request->user(),
            ),
            __('app.consultation.request_sent'),
            fn (array $data) => route('consultations.show', $data['uuid']),
            status: 201,
        );
    }

    /**
     * Workspace page (chat + call). Participants only.
     * Props: consultation (presenter detail), messages (newest-first
     * first history page), messages_has_more, messages_next_cursor.
     */
    public function show(Request $request, string $uuid): Response
    {
        $session = $this->findSession($uuid);
        $this->chat->assertParticipant($request->user(), $session);
        $history = $this->chat->history($session, null, 50);

        return Inertia::render('Consultations/Show', [
            'consultation' => $this->presenter->detail($session, $request->user()),
            'messages' => $history['messages'],
            'messages_has_more' => $history['has_more'],
            'messages_next_cursor' => $history['next_cursor'],
        ]);
    }

    /** JSON poll fallback for state/billing/presence. */
    public function state(Request $request, string $uuid): JsonResponse
    {
        $session = $this->findSession($uuid);

        return $this->consultationJson($request, function () use ($request, $session) {
            $this->chat->assertParticipant($request->user(), $session);

            return $this->presenter->state($session->refresh(), $request->user());
        });
    }

    public function accept(Request $request, string $uuid): JsonResponse|RedirectResponse
    {
        $session = $this->findSession($uuid);

        return $this->consultationAction($request, fn () => $this->presenter->detail(
            $this->consultations->accept($request->user(), $session), $request->user(),
        ), __('app.consultation.accepted'));
    }

    public function reject(Request $request, string $uuid): JsonResponse|RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $session = $this->findSession($uuid);

        return $this->consultationAction($request, fn () => $this->presenter->detail(
            $this->consultations->reject($request->user(), $session, $data['reason'] ?? null), $request->user(),
        ), __('app.consultation.rejected'));
    }

    public function cancel(Request $request, string $uuid): JsonResponse|RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $session = $this->findSession($uuid);

        return $this->consultationAction($request, fn () => $this->presenter->detail(
            $this->consultations->cancel($request->user(), $session, $data['reason'] ?? null), $request->user(),
        ), __('app.consultation.cancelled'));
    }

    /** accepted -> connecting (both clients entering the workspace). */
    public function connect(Request $request, string $uuid): JsonResponse|RedirectResponse
    {
        $session = $this->findSession($uuid);

        return $this->consultationAction($request, fn () => $this->presenter->detail(
            $this->consultations->markConnecting($session, $request->user()), $request->user(),
        ), __('app.consultation.connecting'));
    }

    /** connecting/accepted -> active: starts the billing clock. */
    public function activate(Request $request, string $uuid): JsonResponse|RedirectResponse
    {
        $session = $this->findSession($uuid);

        return $this->consultationAction($request, fn () => $this->presenter->detail(
            $this->consultations->activate($session, $request->user()), $request->user(),
        ), __('app.consultation.started'));
    }

    public function end(Request $request, string $uuid): JsonResponse|RedirectResponse
    {
        $session = $this->findSession($uuid);

        return $this->consultationAction($request, fn () => $this->presenter->detail(
            $this->consultations->end($request->user(), $session), $request->user(),
        ), __('app.consultation.ended'));
    }

    /** Presence heartbeat (XHR). Returns the state payload. */
    public function heartbeat(Request $request, string $uuid): JsonResponse
    {
        $session = $this->findSession($uuid);

        return $this->consultationJson($request, function () use ($request, $session) {
            $this->consultations->heartbeat($request->user(), $session);

            return $this->presenter->state($session->refresh(), $request->user());
        });
    }

    public function review(Request $request, string $uuid): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'body' => ['nullable', 'string', 'max:2000'],
        ]);
        $session = $this->findSession($uuid);

        return $this->consultationAction($request, function () use ($request, $session, $data) {
            $review = $this->reviews->submit($request->user(), $session, $data['rating'], $data['body'] ?? null);

            return [
                'review' => [
                    'id' => $review->id, 'rating' => (int) $review->rating,
                    'body' => $review->body, 'status' => $review->status,
                ],
                'consultation' => $this->presenter->detail($session->refresh(), $request->user()),
            ];
        }, __('app.consultation.review_submitted'), status: 201);
    }

    public function dispute(Request $request, string $uuid): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:128'],
            'details' => ['nullable', 'string', 'max:2000'],
        ]);
        $session = $this->findSession($uuid);

        return $this->consultationAction($request, function () use ($request, $session, $data) {
            $dispute = $this->consultations->dispute(
                $request->user(), $session, $data['reason'], $data['details'] ?? null,
            );

            return [
                'dispute' => $this->presenter->disputeItem($dispute),
                'consultation' => $this->presenter->detail($session->refresh(), $request->user()),
            ];
        }, __('app.consultation.dispute_opened'), status: 201);
    }

    /** @return array<string, mixed> */
    private function pagination($paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'links' => $paginator->linkCollection()->all(),
        ];
    }
}
