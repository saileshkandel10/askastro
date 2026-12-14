<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Concerns\HandlesConsultations;
use App\Http\Controllers\Concerns\RespondsToConsultationActions;
use App\Http\Controllers\Controller;
use App\Modules\Consultations\Models\ConsultationDispute;
use App\Modules\Consultations\Services\AdminConsultationService;
use App\Modules\Consultations\Services\ChatService;
use App\Modules\Consultations\Services\ConsultationPresenter;
use App\Modules\Consultations\Services\ConsultationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin consultations (permission middleware per route):
 * consultations.view list/detail, consultations.billing.view report,
 * consultations.messages.view message content (audit-logged),
 * consultations.disputes.resolve, consultations.adjust.
 * Inertia components (part C): Admin/Consultations/Index,
 * Admin/Consultations/Show, Admin/Consultations/Disputes.
 */
class ConsultationController extends Controller
{
    use HandlesConsultations, RespondsToConsultationActions;

    public function __construct(
        private readonly AdminConsultationService $admin,
        private readonly ConsultationPresenter $presenter,
        private readonly ConsultationService $consultations,
        private readonly ChatService $chat,
    ) {}

    /**
     * Props: consultations[], pagination, filters{state,type,mode,
     * date_from,date_to,q}, report (only with consultations.billing.view,
     * else null), can{...permission booleans}.
     */
    public function index(Request $request): Response
    {
        $filters = $request->only(['state', 'type', 'mode', 'date_from', 'date_to', 'q']);
        $paginator = $this->admin->list($filters, 15);
        $user = $request->user();

        return Inertia::render('Admin/Consultations/Index', [
            'consultations' => collect($paginator->items())
                ->map(fn ($s) => $this->presenter->listItem($s, $user))->all(),
            'pagination' => $this->pagination($paginator),
            'filters' => $filters,
            'report' => $user->hasAnyPermission(['consultations.billing.view', 'consultations.manage'])
                ? $this->admin->report($filters['date_from'] ?? null, $filters['date_to'] ?? null)
                : null,
            'can' => $this->can($request),
        ]);
    }

    /**
     * Props: consultation (detail), billing_logs[] (only with
     * consultations.billing.view/manage, else null), messages (history
     * page, only with consultations.messages.view, else null — viewing
     * writes an audit entry), messages_has_more, can{...}.
     */
    public function show(Request $request, string $uuid): Response
    {
        $session = $this->findSession($uuid);
        $user = $request->user();

        $messages = null;
        $hasMore = false;
        if ($user->hasPermission('consultations.messages.view')) {
            $history = $this->chat->history($session, null, 50);
            $messages = $history['messages'];
            $hasMore = $history['has_more'];
            $this->admin->auditMessageView($user, $session, 'web');
        }

        return Inertia::render('Admin/Consultations/Show', [
            'consultation' => $this->presenter->detail($session, $user),
            'billing_logs' => $user->hasAnyPermission(['consultations.billing.view', 'consultations.manage'])
                ? $session->billingLogs()->get()->map(fn ($log) => [
                    'id' => $log->id,
                    'period_index' => (int) $log->period_index,
                    'period_start' => $log->period_start?->toIso8601String(),
                    'period_end' => $log->period_end?->toIso8601String(),
                    'seconds' => (int) $log->seconds,
                    'rate_paisa_per_minute' => (int) $log->rate_paisa_per_minute,
                    'amount_paisa' => (int) $log->amount_paisa,
                    'status' => $log->status,
                ])->all()
                : null,
            'messages' => $messages,
            'messages_has_more' => $hasMore,
            'can' => $this->can($request),
        ]);
    }

    /** Props: disputes[], pagination, filters{status}, can{...}. */
    public function disputes(Request $request): Response
    {
        $paginator = $this->admin->disputes($request->query('status'), 15);

        return Inertia::render('Admin/Consultations/Disputes', [
            'disputes' => collect($paginator->items())
                ->map(fn ($d) => $this->presenter->disputeItem($d))->all(),
            'pagination' => $this->pagination($paginator),
            'filters' => ['status' => $request->query('status')],
            'can' => $this->can($request),
        ]);
    }

    /** Resolve a dispute: {resolution, refund_paisa?}. */
    public function resolveDispute(Request $request, int $dispute): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'resolution' => ['required', 'string', 'max:2000'],
            'refund_paisa' => ['nullable', 'integer', 'min:0'],
        ]);
        $record = ConsultationDispute::query()->with('session')->findOrFail($dispute);

        return $this->consultationAction($request, fn () => [
            'dispute' => $this->presenter->disputeItem($this->consultations->resolveDispute(
                $request->user(), $record, $data['resolution'], $data['refund_paisa'] ?? 0,
            )),
        ], __('app.consultation.dispute_resolved'));
    }

    /** Manual adjustment: {amount_paisa (signed), reason}. */
    public function adjust(Request $request, string $uuid): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'amount_paisa' => ['required', 'integer', 'not_in:0'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $session = $this->findSession($uuid);

        return $this->consultationAction($request, function () use ($request, $session, $data) {
            $this->admin->adjust($request->user(), $session, $data['amount_paisa'], $data['reason']);

            return ['consultation' => $this->presenter->detail($session->refresh(), $request->user())];
        }, __('app.consultation.adjustment_done'));
    }

    /** Billing history/revenue report as JSON (XHR from admin index). */
    public function report(Request $request): JsonResponse
    {
        $data = $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $this->admin->report($data['date_from'] ?? null, $data['date_to'] ?? null),
        ]);
    }

    /** @return array<string, bool> */
    private function can(Request $request): array
    {
        $user = $request->user();

        return [
            'billing_view' => $user->hasAnyPermission(['consultations.billing.view', 'consultations.manage']),
            'messages_view' => $user->hasPermission('consultations.messages.view'),
            'disputes_resolve' => $user->hasAnyPermission(['consultations.disputes.resolve', 'consultations.manage']),
            'adjust' => $user->hasPermission('consultations.adjust'),
            'manage' => $user->hasPermission('consultations.manage'),
        ];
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
