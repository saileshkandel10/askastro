<?php

namespace App\Modules\Audit\Services;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class AuditLogger
{
    /**
     * Record an auditable action. Actor/IP/user-agent are taken from the
     * current request when available; CLI/seeder calls record a null actor.
     *
     * @param  array<string, mixed>|null  $changes  e.g. ['old' => ..., 'new' => ...]
     * @param  array<string, mixed>|null  $context
     */
    public function log(
        string $action,
        ?Model $subject = null,
        ?array $changes = null,
        ?array $context = null,
        ?User $actor = null,
        ?Request $request = null,
    ): AuditLog {
        $request ??= app()->bound('request') ? request() : null;
        $actor ??= $request?->user();

        return AuditLog::create([
            'actor_id' => $actor?->id,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'changes' => $changes,
            'context' => $context,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
        ]);
    }
}
