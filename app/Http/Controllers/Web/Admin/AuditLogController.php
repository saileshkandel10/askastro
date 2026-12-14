<?php

namespace App\Http\Controllers\Web\Admin;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Read-only audit trail browser. */
class AuditLogController extends AdminController
{
    public function index(Request $request): Response
    {
        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'actor_id' => (string) $request->query('actor_id', ''),
            'action' => trim((string) $request->query('action', '')),
            'subject_type' => (string) $request->query('subject_type', ''),
            'date_from' => (string) $request->query('date_from', ''),
            'date_to' => (string) $request->query('date_to', ''),
        ];

        $logs = AuditLog::query()
            ->with('actor:id,name,email')
            ->when($filters['search'] !== '', fn ($q) => $q->where('action', 'like', $this->like($filters['search'])))
            ->when($filters['action'] !== '', fn ($q) => $q->where('action', $filters['action']))
            ->when($filters['actor_id'] !== '', fn ($q) => $q->where('actor_id', (int) $filters['actor_id']))
            ->when($filters['subject_type'] !== '', fn ($q) => $q->where('subject_type', $filters['subject_type']))
            ->when($filters['date_from'] !== '', fn ($q) => $q->whereDate('created_at', '>=', $filters['date_from']))
            ->when($filters['date_to'] !== '', fn ($q) => $q->whereDate('created_at', '<=', $filters['date_to']))
            ->latest('id')
            ->paginate($this->perPage($request))->withQueryString();

        return Inertia::render('Admin/AuditLogs/Index', [
            'logs' => $this->paginated($logs, fn (AuditLog $log) => $this->summary($log)),
            'filters' => $filters,
            'actions' => AuditLog::query()->distinct()->orderBy('action')->pluck('action')->all(),
            'subjectTypes' => AuditLog::query()->whereNotNull('subject_type')
                ->distinct()->orderBy('subject_type')->pluck('subject_type')
                ->map(fn (string $type) => ['value' => $type, 'label' => class_basename($type)])->all(),
            'actors' => User::query()
                ->whereIn('id', AuditLog::query()->whereNotNull('actor_id')->distinct()->pluck('actor_id'))
                ->orderBy('name')->get(['id', 'name', 'email'])
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email])->all(),
        ]);
    }

    public function show(Request $request, AuditLog $auditLog): Response
    {
        $auditLog->load('actor:id,name,email');

        return Inertia::render('Admin/AuditLogs/Show', [
            'log' => [
                ...$this->summary($auditLog),
                'actor_email' => $auditLog->actor?->email,
                'changes' => $auditLog->changes,
                'context' => $auditLog->context,
                'ip_address' => $auditLog->ip_address,
                'user_agent' => $auditLog->user_agent,
            ],
        ]);
    }

    /** @return array<string, mixed> */
    private function summary(AuditLog $log): array
    {
        return [
            'id' => $log->id, 'action' => $log->action,
            'actor' => $log->actor?->name, 'actor_id' => $log->actor_id,
            'subject_type' => $log->subject_type ? class_basename($log->subject_type) : null,
            'subject_id' => $log->subject_id,
            'created_at' => $log->created_at?->toIso8601String(),
        ];
    }
}
