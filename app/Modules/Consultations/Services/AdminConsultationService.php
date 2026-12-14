<?php

namespace App\Modules\Consultations\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Consultations\Models\ConsultationDispute;
use App\Modules\Consultations\Models\ConsultationSession;
use App\Modules\Finance\Services\WalletService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Admin read/report/adjust operations for consultations, shared by the
 * web admin panel and API v1. Permission checks live in route middleware
 * (consultations.view / billing.view / messages.view / adjust /
 * disputes.resolve); message-content access is additionally audit-logged
 * by the controllers via auditMessageView().
 */
class AdminConsultationService
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Filtered session list. Filters: state, type, mode, date_from,
     * date_to (Y-m-d, on session created_at), q (customer/astrologer
     * name or session uuid).
     *
     * @param  array<string, mixed>  $filters
     */
    public function list(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        return ConsultationSession::query()
            ->with(['request', 'customer', 'astrologerProfile.user', 'participants', 'summary', 'review', 'disputes'])
            ->when(! empty($filters['state']), fn ($q) => $q->where('state', $filters['state']))
            ->when(! empty($filters['type']), fn ($q) => $q->whereHas('request', fn ($r) => $r->where('type', $filters['type'])))
            ->when(! empty($filters['mode']), fn ($q) => $q->whereHas('request', fn ($r) => $r->where('mode', $filters['mode'])))
            ->when(! empty($filters['date_from']), fn ($q) => $q->whereDate('created_at', '>=', $filters['date_from']))
            ->when(! empty($filters['date_to']), fn ($q) => $q->whereDate('created_at', '<=', $filters['date_to']))
            ->when(! empty($filters['q']), function ($q) use ($filters) {
                $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], trim((string) $filters['q'])).'%';
                $q->where(fn ($w) => $w
                    ->where('uuid', 'like', $term)
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $term))
                    ->orWhereHas('astrologerProfile', fn ($p) => $p->where('display_name', 'like', $term)));
            })
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /** @return LengthAwarePaginator<int, ConsultationDispute> */
    public function disputes(?string $status = null, int $perPage = 15): LengthAwarePaginator
    {
        return ConsultationDispute::query()
            ->with(['session.request', 'session.customer', 'session.astrologerProfile', 'raisedBy'])
            ->when($status !== null && $status !== '', fn ($q) => $q->where('status', $status))
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Revenue/billing aggregates for a date range, grouped by day and by
     * consultation type. Completed/disputed sessions only (money actually
     * captured); amounts are integer paisa.
     *
     * @return array<string, mixed>
     */
    public function report(?string $dateFrom = null, ?string $dateTo = null): array
    {
        $base = ConsultationSession::query()
            ->whereIn('state', [ConsultationSession::COMPLETED, ConsultationSession::DISPUTED])
            ->when($dateFrom, fn ($q) => $q->whereDate('ended_at', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('ended_at', '<=', $dateTo));

        $totals = (clone $base)->selectRaw(
            'COUNT(*) as sessions, COALESCE(SUM(billed_seconds),0) as billed_seconds, '
            .'COALESCE(SUM(gross_paisa),0) as gross_paisa, '
            .'COALESCE(SUM(commission_paisa),0) as commission_paisa, '
            .'COALESCE(SUM(net_paisa),0) as net_paisa'
        )->first();

        $byType = (clone $base)
            ->join('consultation_requests', 'consultation_requests.id', '=', 'consultation_sessions.consultation_request_id')
            ->groupBy('consultation_requests.type')
            ->selectRaw(
                'consultation_requests.type as type, COUNT(*) as sessions, '
                .'COALESCE(SUM(consultation_sessions.gross_paisa),0) as gross_paisa, '
                .'COALESCE(SUM(consultation_sessions.commission_paisa),0) as commission_paisa, '
                .'COALESCE(SUM(consultation_sessions.net_paisa),0) as net_paisa'
            )->get();

        $byDay = (clone $base)
            ->groupByRaw('DATE(ended_at)')
            ->orderByRaw('DATE(ended_at)')
            ->selectRaw(
                'DATE(ended_at) as day, COUNT(*) as sessions, '
                .'COALESCE(SUM(gross_paisa),0) as gross_paisa, '
                .'COALESCE(SUM(commission_paisa),0) as commission_paisa, '
                .'COALESCE(SUM(net_paisa),0) as net_paisa'
            )->get();

        $cast = fn ($row, array $ints) => collect($row)->map(
            fn ($v, $k) => in_array($k, $ints, true) ? (int) $v : $v,
        )->all();
        $intKeys = ['sessions', 'billed_seconds', 'gross_paisa', 'commission_paisa', 'net_paisa'];

        return [
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'totals' => $cast($totals->toArray(), $intKeys),
            'by_type' => $byType->map(fn ($r) => $cast($r->toArray(), $intKeys))->all(),
            'by_day' => $byDay->map(fn ($r) => $cast($r->toArray(), $intKeys))->all(),
            'open_disputes' => ConsultationDispute::query()->whereIn('status', ['open', 'under_review'])->count(),
        ];
    }

    /**
     * Manual billing adjustment against a session: credits/debits the
     * customer's wallet through the ledger (WalletService::adjust),
     * reason required, audit-logged. Positive = credit customer.
     */
    public function adjust(User $admin, ConsultationSession $session, int $signedPaisa, string $reason): void
    {
        if ($signedPaisa === 0 || trim($reason) === '') {
            throw ValidationException::withMessages([
                'amount_paisa' => __('app.consultation.adjustment_invalid'),
            ]);
        }

        DB::transaction(function () use ($admin, $session, $signedPaisa, $reason) {
            $wallet = $this->wallets->customerWallet($session->customer, $session->currency);
            $this->wallets->adjust(
                $wallet,
                $signedPaisa,
                'Consultation adjustment '.$session->uuid.': '.trim($reason),
                'consultation-adjust:'.$session->uuid.':'.Str::uuid(),
                $admin,
            );
            $this->audit->log('consultation.adjusted', $session, null, [
                'amount_paisa' => $signedPaisa,
                'reason' => trim($reason),
                'customer_id' => $session->customer_id,
            ], $admin);
        });
    }

    /** Audit entry whenever an admin views chat message content. */
    public function auditMessageView(User $admin, ConsultationSession $session, string $via): void
    {
        $this->audit->log('consultation.messages_viewed', $session, null, [
            'via' => $via,
        ], $admin);
    }
}
