<?php

namespace App\Modules\Consultations\Services;

use App\Models\User;
use App\Modules\Consultations\Events\MessageReceipt;
use App\Modules\Consultations\Events\MessageSent;
use App\Modules\Consultations\Exceptions\ConsultationStateException;
use App\Modules\Consultations\Models\ChatAttachment;
use App\Modules\Consultations\Models\ChatMessage;
use App\Modules\Consultations\Models\ConsultationSession;
use App\Modules\Consultations\Support\ConsultationConfig;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Consultation chat: text + attachments, delivery/read receipts, cursor
 * history. Messages may be sent only while the session is CONNECTING or
 * ACTIVE; after completion (or any terminal state) the thread is
 * read-only history for the participants (and, audited, for admins with
 * consultations.messages.view). Typing indicators are client-side Echo
 * whispers on the private channel — there is intentionally no server
 * typing endpoint.
 *
 * Broadcast failures are logged and never fail the send: the message row
 * is the source of truth and clients reconcile via history/state polling.
 */
class ChatService
{
    /** Allowed attachment mime => stored extension. Images + documents only. */
    public const ATTACHMENT_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'application/pdf' => 'pdf',
        'text/plain' => 'txt',
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
    ];

    /** Private disk (storage/app/private); downloads are controller-mediated. */
    public const DISK = 'local';

    public function __construct(
        private readonly ConsultationConfig $config,
        private readonly ConsultationPresenter $presenter,
    ) {}

    public function isParticipant(User $user, ConsultationSession $session): bool
    {
        return $user->id === $session->customer_id
            || $user->id === $session->astrologerProfile?->user_id
            || $session->participants()->where('user_id', $user->id)->exists();
    }

    /** @throws AuthorizationException when the user is not a participant */
    public function assertParticipant(User $user, ConsultationSession $session): void
    {
        $session->loadMissing('astrologerProfile');
        if (! $this->isParticipant($user, $session)) {
            throw new AuthorizationException(__('app.consultation.not_participant'));
        }
    }

    /**
     * Send a text message. Idempotent on $clientUuid: a retry returns the
     * already-persisted message instead of creating a duplicate.
     */
    public function sendMessage(User $user, ConsultationSession $session, string $body, ?string $clientUuid = null): ChatMessage
    {
        $this->assertParticipant($user, $session);

        if ($existing = $this->dedupe($user, $session, $clientUuid)) {
            return $existing;
        }

        $body = trim($body);
        if ($body === '' || mb_strlen($body) > 4000) {
            throw ValidationException::withMessages(['body' => __('app.consultation.message_invalid')]);
        }
        $this->assertChatOpen($session);

        $message = ChatMessage::create([
            'uuid' => (string) Str::uuid(),
            'consultation_session_id' => $session->id,
            'sender_id' => $user->id,
            'body' => $body,
            'type' => 'text',
            'client_uuid' => $clientUuid,
        ]);
        $message->setRelation('session', $session);
        $this->broadcast(new MessageSent($message));

        return $message;
    }

    /**
     * Send an image/document attachment (validated mime + size from the
     * consultation.chat_attachments_max_kb setting, private disk).
     * Idempotent on $clientUuid like sendMessage().
     */
    public function sendAttachment(User $user, ConsultationSession $session, UploadedFile $file, ?string $clientUuid = null, ?string $body = null): ChatMessage
    {
        $this->assertParticipant($user, $session);

        if ($existing = $this->dedupe($user, $session, $clientUuid)) {
            return $existing;
        }

        $mime = $file->getMimeType() ?? '';
        if (! isset(self::ATTACHMENT_MIMES[$mime])) {
            throw ValidationException::withMessages(['attachment' => __('app.consultation.attachment_type_invalid')]);
        }
        if ($file->getSize() > $this->config->chatAttachmentsMaxKb() * 1024) {
            throw ValidationException::withMessages(['attachment' => __('app.consultation.attachment_too_large', [
                'max' => $this->config->chatAttachmentsMaxKb(),
            ])]);
        }
        $this->assertChatOpen($session);

        $isImage = str_starts_with($mime, 'image/');
        $path = $file->storeAs(
            'consultations/'.$session->uuid.'/attachments',
            Str::uuid().'.'.self::ATTACHMENT_MIMES[$mime],
            self::DISK,
        );
        if ($path === false) {
            throw ValidationException::withMessages(['attachment' => __('app.consultation.attachment_upload_failed')]);
        }

        try {
            $message = DB::transaction(function () use ($user, $session, $body, $clientUuid, $isImage, $path, $file, $mime) {
                $message = ChatMessage::create([
                    'uuid' => (string) Str::uuid(),
                    'consultation_session_id' => $session->id,
                    'sender_id' => $user->id,
                    'body' => $body !== null && trim($body) !== '' ? trim($body) : null,
                    'type' => $isImage ? 'image' : 'document',
                    'client_uuid' => $clientUuid,
                ]);
                ChatAttachment::create([
                    'chat_message_id' => $message->id,
                    'disk' => self::DISK,
                    'path' => $path,
                    'original_name' => $file->getClientOriginalName(),
                    'mime' => $mime,
                    'size' => $file->getSize(),
                ]);

                return $message;
            });
        } catch (\Throwable $e) {
            Storage::disk(self::DISK)->delete($path);
            throw $e;
        }

        $message->setRelation('session', $session);
        $message->load('attachments');
        $this->broadcast(new MessageSent($message));

        return $message;
    }

    /**
     * Mark the other party's messages delivered up to $upToMessageId
     * (null = all). Returns how many rows changed.
     */
    public function markDelivered(User $user, ConsultationSession $session, ?int $upToMessageId = null): int
    {
        return $this->markReceipt($user, $session, 'delivered', $upToMessageId);
    }

    /**
     * Mark the other party's messages read up to $upToMessageId
     * (null = all); reading also implies delivered.
     */
    public function markRead(User $user, ConsultationSession $session, ?int $upToMessageId = null): int
    {
        return $this->markReceipt($user, $session, 'read', $upToMessageId);
    }

    /**
     * Cursor history, newest first. Pass the last seen message id as
     * $beforeId to page backwards. Clients reverse for display.
     *
     * @return array{messages: list<array<string, mixed>>, has_more: bool, next_cursor: ?int}
     */
    public function history(ConsultationSession $session, ?int $beforeId = null, int $limit = 50, string $downloadRoute = 'consultations.attachments.download'): array
    {
        $limit = max(1, min($limit, 100));
        $rows = ChatMessage::query()
            ->where('consultation_session_id', $session->id)
            ->when($beforeId !== null, fn ($q) => $q->where('id', '<', $beforeId))
            ->with('attachments')
            ->orderByDesc('id')
            ->limit($limit + 1)
            ->get();

        $hasMore = $rows->count() > $limit;
        $page = $rows->take($limit);

        return [
            'messages' => $page->map(fn (ChatMessage $m) => $this->presenter->message(
                $m->setRelation('session', $session), $downloadRoute,
            ))->values()->all(),
            'has_more' => $hasMore,
            'next_cursor' => $hasMore ? $page->last()?->id : null,
        ];
    }

    private function markReceipt(User $user, ConsultationSession $session, string $kind, ?int $upToMessageId): int
    {
        $this->assertParticipant($user, $session);
        $now = now();

        $query = ChatMessage::query()
            ->where('consultation_session_id', $session->id)
            ->where('sender_id', '!=', $user->id)
            ->whereNotNull('sender_id')
            ->when($upToMessageId !== null, fn ($q) => $q->where('id', '<=', $upToMessageId));

        if ($kind === 'delivered') {
            $count = (clone $query)->whereNull('delivered_at')->update(['delivered_at' => $now]);
        } else {
            $count = (clone $query)->whereNull('read_at')->update(['read_at' => $now]);
            (clone $query)->whereNull('delivered_at')->update(['delivered_at' => $now]);
        }

        if ($count > 0) {
            $this->broadcast(new MessageReceipt($session, $user->id, $kind, $upToMessageId, $count));
        }

        return $count;
    }

    private function dedupe(User $user, ConsultationSession $session, ?string $clientUuid): ?ChatMessage
    {
        if ($clientUuid === null || $clientUuid === '') {
            return null;
        }
        $existing = ChatMessage::query()->where('client_uuid', $clientUuid)->first();
        if ($existing === null) {
            return null;
        }
        if ($existing->consultation_session_id !== $session->id || $existing->sender_id !== $user->id) {
            throw ValidationException::withMessages(['client_uuid' => __('app.consultation.message_invalid')]);
        }
        $existing->setRelation('session', $session);
        $existing->load('attachments');

        return $existing;
    }

    private function assertChatOpen(ConsultationSession $session): void
    {
        if (! in_array($session->state, [ConsultationSession::CONNECTING, ConsultationSession::ACTIVE], true)) {
            throw new ConsultationStateException(
                $session->state, null, __('app.consultation.chat_closed'),
            );
        }
    }

    private function broadcast(object $event): void
    {
        try {
            event($event);
        } catch (\Throwable $e) {
            Log::warning('Consultation chat broadcast failed', [
                'event' => $event::class, 'error' => $e->getMessage(),
            ]);
        }
    }
}
