<?php

namespace App\Http\Controllers\Api\V1\Consultations;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\Concerns\HandlesConsultations;
use App\Modules\Consultations\Models\ConsultationDispute;
use App\Modules\Consultations\Services\AdminConsultationService;
use App\Modules\Consultations\Services\ChatService;
use App\Modules\Consultations\Services\ConsultationPresenter;
use App\Modules\Consultations\Services\ConsultationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** API v1 admin parity for consultations (same permissions as web). */
class AdminConsultationApiController extends ApiController
{
    use HandlesConsultations;

    public function __construct(
        private readonly AdminConsultationService $admin,
        private readonly ConsultationPresenter $presenter,
        private readonly ConsultationService $consultations,
        private readonly ChatService $chat,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->only(['state', 'type', 'mode', 'date_from', 'date_to', 'q']);
        $paginator = $this->admin->list($filters, $this->perPage($request));

        return $this->success([
            'consultations' => collect($paginator->items())
                ->map(fn ($s) => $this->presenter->listItem($s, $request->user()))->all(),
            'pagination' => $this->pagination($paginator),
            'filters' => $filters,
        ]);
    }

    public function show(Request $request, string $uuid): JsonResponse
    {
        $session = $this->findSession($uuid);
        $user = $request->user();

        $messages = null;
        $hasMore = false;
        if ($user->hasPermission('consultations.messages.view')) {
            $history = $this->chat->history(
                $session, null, 50, 'api.v1.consultations.attachments.download',
            );
            $messages = $history['messages'];
            $hasMore = $history['has_more'];
            $this->admin->auditMessageView($user, $session, 'api');
        }

        return $this->success([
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
        ]);
    }

    public function disputes(Request $request): JsonResponse
    {
        $paginator = $this->admin->disputes($request->query('status'), $this->perPage($request));

        return $this->success([
            'disputes' => collect($paginator->items())
                ->map(fn ($d) => $this->presenter->disputeItem($d))->all(),
            'pagination' => $this->pagination($paginator),
        ]);
    }

    public function resolveDispute(Request $request, int $dispute): JsonResponse
    {
        $data = $request->validate([
            'resolution' => ['required', 'string', 'max:2000'],
            'refund_paisa' => ['nullable', 'integer', 'min:0'],
        ]);
        $record = ConsultationDispute::query()->with('session')->findOrFail($dispute);
        $resolved = $this->consultations->resolveDispute(
            $request->user(), $record, $data['resolution'], $data['refund_paisa'] ?? 0,
        );

        return $this->success(
            ['dispute' => $this->presenter->disputeItem($resolved)],
            __('app.consultation.dispute_resolved'),
        );
    }

    public function adjust(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate([
            'amount_paisa' => ['required', 'integer', 'not_in:0'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $session = $this->findSession($uuid);
        $this->admin->adjust($request->user(), $session, $data['amount_paisa'], $data['reason']);

        return $this->success(
            ['consultation' => $this->presenter->detail($session->refresh(), $request->user())],
            __('app.consultation.adjustment_done'),
        );
    }

    public function report(Request $request): JsonResponse
    {
        $data = $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return $this->success($this->admin->report($data['date_from'] ?? null, $data['date_to'] ?? null));
    }
}
