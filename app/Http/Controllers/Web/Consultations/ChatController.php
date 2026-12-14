<?php

namespace App\Http\Controllers\Web\Consultations;

use App\Http\Controllers\Concerns\HandlesConsultations;
use App\Http\Controllers\Concerns\RespondsToConsultationActions;
use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Consultations\Models\ChatAttachment;
use App\Modules\Consultations\Rtc\RtcTokenService;
use App\Modules\Consultations\Services\CallEventService;
use App\Modules\Consultations\Services\ChatService;
use App\Modules\Consultations\Services\ConsultationPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Workspace XHR endpoints: chat messages/receipts/attachments, Agora
 * token (join + renewal) and client call events. All JSON envelope.
 * Typing is an Echo whisper on the private channel — no endpoint.
 */
class ChatController extends Controller
{
    use HandlesConsultations, RespondsToConsultationActions;

    public function __construct(
        private readonly ChatService $chat,
        private readonly ConsultationPresenter $presenter,
        private readonly RtcTokenService $rtcTokens,
        private readonly CallEventService $callEvents,
        private readonly AuditLogger $audit,
    ) {}

    /** Cursor history, newest first: ?before_id=&limit= */
    public function messages(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate([
            'before_id' => ['nullable', 'integer', 'min:1'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $session = $this->findSession($uuid);

        return $this->consultationJson($request, function () use ($request, $session, $data) {
            $this->chat->assertParticipant($request->user(), $session);

            return $this->chat->history($session, $data['before_id'] ?? null, $data['limit'] ?? 50);
        });
    }

    public function storeMessage(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:4000'],
            'client_uuid' => ['nullable', 'uuid'],
        ]);
        $session = $this->findSession($uuid);

        return $this->consultationJson($request, fn () => [
            'message' => $this->presenter->message($this->chat->sendMessage(
                $request->user(), $session, $data['body'], $data['client_uuid'] ?? null,
            )),
        ], status: 201);
    }

    public function markRead(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate(['up_to_message_id' => ['nullable', 'integer', 'min:1']]);
        $session = $this->findSession($uuid);

        return $this->consultationJson($request, fn () => [
            'updated' => $this->chat->markRead($request->user(), $session, $data['up_to_message_id'] ?? null),
        ]);
    }

    public function markDelivered(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate(['up_to_message_id' => ['nullable', 'integer', 'min:1']]);
        $session = $this->findSession($uuid);

        return $this->consultationJson($request, fn () => [
            'updated' => $this->chat->markDelivered($request->user(), $session, $data['up_to_message_id'] ?? null),
        ]);
    }

    /** Multipart upload: attachment (file), client_uuid?, body? */
    public function storeAttachment(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate([
            'attachment' => ['required', 'file'],
            'client_uuid' => ['nullable', 'uuid'],
            'body' => ['nullable', 'string', 'max:4000'],
        ]);
        $session = $this->findSession($uuid);

        return $this->consultationJson($request, fn () => [
            'message' => $this->presenter->message($this->chat->sendAttachment(
                $request->user(), $session, $request->file('attachment'),
                $data['client_uuid'] ?? null, $data['body'] ?? null,
            )),
        ], status: 201);
    }

    /**
     * Attachment download: participants, or staff holding
     * consultations.messages.view (admin downloads are audit-logged).
     */
    public function downloadAttachment(Request $request, string $uuid, int $attachment): StreamedResponse
    {
        $session = $this->findSession($uuid);
        $user = $request->user();
        $isParticipant = $this->chat->isParticipant($user, $session);
        abort_unless(
            $isParticipant || $user->hasPermission('consultations.messages.view'),
            403,
        );

        $record = ChatAttachment::query()
            ->whereKey($attachment)
            ->whereHas('message', fn ($q) => $q->where('consultation_session_id', $session->id))
            ->firstOrFail();

        if (! $isParticipant) {
            $this->audit->log('consultation.attachment_downloaded', $session, null, [
                'attachment_id' => $record->id,
            ], $user);
        }

        $disk = config('filesystems.disks.'.$record->disk) ? $record->disk : ChatService::DISK;
        abort_unless(Storage::disk($disk)->exists($record->path), 404);

        return Storage::disk($disk)->download($record->path, $record->original_name);
    }

    /** Agora publisher token; same endpoint renews before expiry. */
    public function rtcToken(Request $request, string $uuid): JsonResponse
    {
        $session = $this->findSession($uuid);

        return $this->consultationJson($request, fn () => $this->rtcTokens->issueToken($request->user(), $session));
    }

    /** Client call event: {event_type, client_event_id?, payload?} */
    public function callEvent(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate([
            'event_type' => ['required', 'string', 'max:64'],
            'client_event_id' => ['nullable', 'string', 'max:128'],
            'payload' => ['nullable', 'array'],
        ]);
        $session = $this->findSession($uuid);

        return $this->consultationJson($request, function () use ($request, $session, $data) {
            $event = $this->callEvents->recordClientEvent(
                $request->user(), $session, $data['event_type'],
                $data['payload'] ?? [], $data['client_event_id'] ?? null,
            );

            return ['id' => $event->id, 'event_type' => $event->event_type, 'recorded' => true];
        }, status: 201);
    }
}
