<?php
namespace App\Modules\Support\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Notifications\Services\NotificationDeliveryService;
use App\Modules\Support\Models\SupportAttachment;
use App\Modules\Support\Models\SupportCategory;
use App\Modules\Support\Models\SupportMessage;
use App\Modules\Support\Models\SupportTicket;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Support tickets + contact-form inbox. Internal notes are staff-only and
 * never serialized to customers. Attachments on the private local disk.
 */
class SupportService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly NotificationDeliveryService $notifications,
    ) {}

    public function createTicket(?User $user, array $data, array $attachments = []): SupportTicket
    {
        $category = isset($data['category_id'])
            ? SupportCategory::query()->where('is_active', true)->find($data['category_id'])
            : (isset($data['category']) ? SupportCategory::query()->where('slug', $data['category'])->where('is_active', true)->first() : null);
        $priority = in_array($data['priority'] ?? 'normal', ['low','normal','high','urgent'], true) ? ($data['priority'] ?? 'normal') : 'normal';
        $slaHours = $category?->sla_hours ?? 48;
        if ($priority === 'urgent') $slaHours = min($slaHours, 4);
        if ($priority === 'high') $slaHours = min($slaHours, 24);
        $ticket = SupportTicket::create([
            'user_id' => $user?->id,
            'guest_name' => $user ? null : ($data['name'] ?? null),
            'guest_email' => $user ? null : ($data['email'] ?? null),
            'category_id' => $category?->id,
            'subject' => $data['subject'], 'priority' => $priority, 'status' => 'open',
            'source' => $data['source'] ?? 'web', 'sla_due_at' => now()->addHours($slaHours),
        ]);
        $message = $ticket->messages()->create([
            'user_id' => $user?->id, 'body' => $data['message'], 'is_internal' => false, 'is_staff' => false,
        ]);
        $this->storeAttachments($ticket, $message, $attachments);
        $this->audit->log('support.ticket_created', $ticket, actor: $user);
        if ($user) {
            $this->notifications->send($user, 'support_ticket_created', 'support',
                ['reference' => $ticket->reference], '/support/'.$ticket->uuid, ['in_app', 'email']);
        }
        return $ticket->fresh(['category','messages.attachments','attachments']);
    }

    public function reply(User $actor, SupportTicket $ticket, string $body, bool $internal = false, array $attachments = []): SupportMessage
    {
        $isStaff = $actor->hasPermission('support.tickets.manage');
        if ($internal && ! $isStaff) abort(403);
        if (! $isStaff && $ticket->user_id !== $actor->id) abort(404);
        $message = $ticket->messages()->create([
            'user_id' => $actor->id, 'body' => $body, 'is_internal' => $internal, 'is_staff' => $isStaff,
        ]);
        $this->storeAttachments($ticket, $message, $attachments);
        if ($isStaff && ! $internal) {
            $attrs = ['status' => $ticket->status === 'open' ? 'in_progress' : $ticket->status];
            if (! $ticket->first_response_at) $attrs['first_response_at'] = now();
            $ticket->update($attrs);
            if ($ticket->user) {
                $this->notifications->send($ticket->user, 'support_ticket_reply', 'support',
                    ['reference' => $ticket->reference], '/support/'.$ticket->uuid, ['in_app', 'email']);
            }
        } elseif (! $isStaff && in_array($ticket->status, ['resolved','closed','pending'], true)) {
            $ticket->update(['status' => 'open', 'resolved_at' => null, 'closed_at' => null]);
        }
        $this->audit->log($internal ? 'support.internal_note' : 'support.reply', $ticket, actor: $actor);
        return $message->load('attachments');
    }

    public function updateTicket(User $actor, SupportTicket $ticket, array $data): SupportTicket
    {
        $attrs = array_intersect_key($data, array_flip(['status','priority','assigned_to','category_id']));
        if (($attrs['status'] ?? null) === 'resolved' && ! $ticket->resolved_at) $attrs['resolved_at'] = now();
        if (($attrs['status'] ?? null) === 'closed') $attrs['closed_at'] = now();
        if (in_array($attrs['status'] ?? null, ['open','in_progress'], true)) { $attrs['resolved_at'] = null; $attrs['closed_at'] = null; }
        $ticket->update($attrs);
        $this->audit->log('support.ticket_updated', $ticket, actor: $actor, context: $attrs);
        if ($ticket->user && isset($attrs['status'])) {
            $this->notifications->send($ticket->user, 'support_ticket_status', 'support',
                ['reference' => $ticket->reference, 'status' => $attrs['status']], '/support/'.$ticket->uuid, ['in_app']);
        }
        return $ticket->fresh(['category','assignee']);
    }

    public function rate(User $user, SupportTicket $ticket, int $rating, ?string $comment = null): SupportTicket
    {
        abort_unless($ticket->user_id === $user->id, 404);
        abort_unless(in_array($ticket->status, ['resolved','closed'], true), 422);
        $ticket->update(['satisfaction_rating' => max(1, min(5, $rating)), 'satisfaction_comment' => $comment]);
        return $ticket;
    }

    /** Sniffed mime => stored extension (Phase 11 upload hardening). */
    private const ATTACHMENT_MIMES = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
        'application/pdf' => 'pdf', 'text/plain' => 'txt',
    ];

    private function storeAttachments(SupportTicket $ticket, SupportMessage $message, array $files): void
    {
        foreach ($files as $file) {
            if (! $file instanceof UploadedFile) continue;
            // Mime is sniffed from file contents, never the client name;
            // stored filename/extension are server-generated.
            $mime = $file->getMimeType() ?? '';
            if (! isset(self::ATTACHMENT_MIMES[$mime]) || $file->getSize() > 10 * 1024 * 1024) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'attachments' => [__('app.phase11.security.attachment_type_not_allowed')],
                ]);
            }
            $path = $file->storeAs('support/'.$ticket->uuid,
                \Illuminate\Support\Str::uuid().'.'.self::ATTACHMENT_MIMES[$mime], 'local');
            SupportAttachment::create([
                'ticket_id' => $ticket->id, 'message_id' => $message->id, 'disk' => 'local',
                'path' => $path, 'original_name' => $file->getClientOriginalName(),
                'mime' => $file->getMimeType(), 'size' => $file->getSize() ?: 0,
            ]);
        }
    }

    public function downloadAttachment(User $actor, SupportAttachment $attachment)
    {
        $ticket = $attachment->ticket;
        $isStaff = $actor->hasPermission('support.tickets.manage');
        abort_unless($isStaff || $ticket->user_id === $actor->id, 404);
        // Internal-note attachments are staff-only.
        if ($attachment->message_id && $attachment->message?->is_internal && ! $isStaff) abort(404);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);
        $this->audit->log('support.attachment_downloaded', $attachment, actor: $actor);
        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name);
    }

    public static function present(SupportTicket $t, bool $staff = false, bool $full = true): array
    {
        $out = [
            'id' => $t->id, 'uuid' => $t->uuid, 'reference' => $t->reference,
            'subject' => $t->subject, 'priority' => $t->priority, 'status' => $t->status, 'source' => $t->source,
            'category' => $t->category ? ['id' => $t->category->id, 'slug' => $t->category->slug, 'name' => $t->category->localized('name')] : null,
            'sla_due_at' => $t->sla_due_at?->toIso8601String(),
            'sla_breached' => $t->sla_due_at && $t->sla_due_at->isPast() && ! in_array($t->status, ['resolved','closed'], true),
            'first_response_at' => $t->first_response_at?->toIso8601String(),
            'resolved_at' => $t->resolved_at?->toIso8601String(),
            'satisfaction_rating' => $t->satisfaction_rating, 'satisfaction_comment' => $t->satisfaction_comment,
            'created_at' => $t->created_at?->toIso8601String(), 'updated_at' => $t->updated_at?->toIso8601String(),
        ];
        if ($staff) {
            $out += ['user_id' => $t->user_id, 'user_name' => $t->user?->name, 'user_email' => $t->user?->email,
                'guest_name' => $t->guest_name, 'guest_email' => $t->guest_email,
                'assigned_to' => $t->assigned_to, 'assignee_name' => $t->assignee?->name];
        }
        if ($full) {
            $messages = $t->relationLoaded('messages') ? $t->messages : $t->messages()->with('attachments','user')->get();
            $out['messages'] = $messages
                ->filter(fn ($m) => $staff || ! $m->is_internal)
                ->map(fn ($m) => [
                    'id' => $m->id, 'body' => $m->body, 'is_internal' => $staff ? (bool) $m->is_internal : false,
                    'is_staff' => (bool) $m->is_staff, 'author_name' => $m->user?->name,
                    'created_at' => $m->created_at?->toIso8601String(),
                    'attachments' => $m->attachments->map(fn ($a) => ['id' => $a->id, 'original_name' => $a->original_name, 'size' => (int) $a->size])->all(),
                ])->values()->all();
        }
        return $out;
    }
}
