<?php

namespace App\Http\Controllers\Api\V1;

use App\Modules\Audit\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** API v1 admin audit logs (read-only). */
class AdminAuditLogController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $logs = AuditLog::query()->with('actor:id,name,email')
            ->when($request->query('action'), fn ($q) => $q->where('action', $request->query('action')))
            ->when($request->query('actor_id'), fn ($q) => $q->where('actor_id', (int) $request->query('actor_id')))
            ->when($request->query('subject_type'), fn ($q) => $q->where('subject_type', $request->query('subject_type')))
            ->when($request->query('date_from'), fn ($q) => $q->whereDate('created_at', '>=', $request->query('date_from')))
            ->when($request->query('date_to'), fn ($q) => $q->whereDate('created_at', '<=', $request->query('date_to')))
            ->latest('id')
            ->paginate(min(max((int) $request->query('per_page', 15), 5), 100));

        return $this->success([
            'audit_logs' => collect($logs->items())->map(fn (AuditLog $log) => $this->props($log))->all(),
            'pagination' => [
                'current_page' => $logs->currentPage(), 'last_page' => $logs->lastPage(),
                'per_page' => $logs->perPage(), 'total' => $logs->total(),
            ],
        ]);
    }

    public function show(Request $request, AuditLog $auditLog): JsonResponse
    {
        return $this->success(['audit_log' => $this->props($auditLog->load('actor:id,name,email'), true)]);
    }

    /** @return array<string, mixed> */
    private function props(AuditLog $log, bool $detail = false): array
    {
        $props = [
            'id' => $log->id, 'action' => $log->action,
            'actor' => $log->actor ? ['id' => $log->actor->id, 'name' => $log->actor->name, 'email' => $log->actor->email] : null,
            'subject_type' => $log->subject_type, 'subject_id' => $log->subject_id,
            'created_at' => $log->created_at?->toIso8601String(),
        ];
        if ($detail) {
            $props += [
                'changes' => $log->changes, 'context' => $log->context,
                'ip_address' => $log->ip_address, 'user_agent' => $log->user_agent,
            ];
        }

        return $props;
    }
}
