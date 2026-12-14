<?php

namespace App\Http\Controllers\Api\V1\Consultations;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\Concerns\HandlesConsultations;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Consultations\Models\ChatAttachment;
use App\Modules\Consultations\Models\ConsultationSession;
use App\Modules\Consultations\Rtc\RtcTokenService;
use App\Modules\Consultations\Services\CallEventService;
use App\Modules\Consultations\Services\ChatService;
use App\Modules\Consultations\Services\ConsultationPresenter;
use App\Modules\Consultations\Services\ConsultationService;
use App\Modules\Consultations\Services\ReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * API v1 parity for consultations (Flutter-ready): same services,
 * presenter shapes and validation as the web workspace. Domain
 * exceptions are mapped to the error envelope in bootstrap/app.php
 * (state 422, insufficient funds 422, Agora unconfigured 503).
 */
class ConsultationApiController extends ApiController
{
    use HandlesConsultations;

    private const DOWNLOAD_ROUTE = 'api.v1.consultations.attachments.download';

    public function __construct(
        private readonly ConsultationService $consultations,
        private readonly ConsultationPresenter $presenter,
        private readonly ChatService $chat,
        private readonly ReviewService $reviews,
        private readonly RtcTokenService $rtcTokens,
        private readonly CallEventService $callEvents,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = ConsultationSession::query()
            ->with(['request', 'customer', 'astrologerProfile.user', 'participants', 'summary', 'review', 'disputes'])
            ->where('customer_id', $request->user()->id)
            ->when($request->query('state'), fn ($q, $s) => $q->where('state', $s))
            ->latest('id')
            ->paginate($this->perPage($request));

        return $this->success([
            'consultations' => collect($paginator->items())
                ->map(fn ($s) => $this->presenter->listItem($s, $request->user()))->all(),
            'pagination' => $this->pagination($paginator),
        ]);
    }

    public function astrologerIndex(Request $request): JsonResponse
    {
        $profile = AstrologerProfile::query()->where('user_id', $request->user()->id)->first();
        abort_if($profile === null, 403);

        $base = ConsultationSession::query()
            ->with(['request', 'customer', 'astrologerProfile.user', 'participants', 'summary', 'review', 'disputes'])
            ->where('astrologer_profile_id', $profile->id);
        $incoming = (clone $base)->where('state', ConsultationSession::REQUESTED)
            ->latest('id')->limit(20)->get();
        $paginator = (clone $base)
            ->when($request->query('state'), fn ($q, $s) => $q->where('state', $s))
            ->latest('id')->paginate($this->perPage($request));

        return $this->success([
            'incoming' => $incoming->map(fn ($s) => $this->presenter->listItem($s, $request->user()))->all(),
            'consultations' => collect($paginator->items())
                ->map(fn ($s) => $this->presenter->listItem($s, $request->user()))->all(),
            'pagination' => $this->pagination($paginator),
            'earnings_estimate_paisa' => (int) ConsultationSession::query()
                ->where('astrologer_profile_id', $profile->id)
                ->whereIn('state', [ConsultationSession::COMPLETED, ConsultationSession::DISPUTED])
                ->sum('net_paisa'),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $session = $this->createConsultation($request, $this->consultations);

        return $this->success(
            $this->presenter->detail($session, $request->user()),
            __('app.consultation.request_sent'),
            201,
        );
    }

    public function show(Request $request, string $uuid): JsonResponse
    {
        $session = $this->findSession($uuid);
        $this->chat->assertParticipant($request->user(), $session);
        $history = $this->chat->history($session, null, 50, self::DOWNLOAD_ROUTE);

        return $this->success([
            'consultation' => $this->presenter->detail($session, $request->user()),
            'messages' => $history['messages'],
            'messages_has_more' => $history['has_more'],
            'messages_next_cursor' => $history['next_cursor'],
        ]);
    }

    public function state(Request $request, string $uuid): JsonResponse
    {
        $session = $this->findSession($uuid);
        $this->chat->assertParticipant($request->user(), $session);

        return $this->success($this->presenter->state($session->refresh(), $request->user()));
    }

    public function accept(Request $request, string $uuid): JsonResponse
    {
        return $this->transition($request, $uuid, fn ($s) => $this->consultations->accept($request->user(), $s), 'accepted');
    }

    public function reject(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        return $this->transition($request, $uuid, fn ($s) => $this->consultations->reject($request->user(), $s, $data['reason'] ?? null), 'rejected');
    }

    public function cancel(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        return $this->transition($request, $uuid, fn ($s) => $this->consultations->cancel($request->user(), $s, $data['reason'] ?? null), 'cancelled');
    }

    public function connect(Request $request, string $uuid): JsonResponse
    {
        return $this->transition($request, $uuid, fn ($s) => $this->consultations->markConnecting($s, $request->user()), 'connecting');
    }

    public function activate(Request $request, string $uuid): JsonResponse
    {
        return $this->transition($request, $uuid, fn ($s) => $this->consultations->activate($s, $request->user()), 'started');
    }

    public function end(Request $request, string $uuid): JsonResponse
    {
        return $this->transition($request, $uuid, fn ($s) => $this->consultations->end($request->user(), $s), 'ended');
    }

    public function heartbeat(Request $request, string $uuid): JsonResponse
    {
        $session = $this->findSession($uuid);
        $this->consultations->heartbeat($request->user(), $session);

        return $this->success($this->presenter->state($session->refresh(), $request->user()));
    }

    public function review(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'body' => ['nullable', 'string', 'max:2000'],
        ]);
        $session = $this->findSession($uuid);
        $review = $this->reviews->submit($request->user(), $session, $data['rating'], $data['body'] ?? null);

        return $this->success([
            'review' => [
                'id' => $review->id, 'rating' => (int) $review->rating,
                'body' => $review->body, 'status' => $review->status,
            ],
            'consultation' => $this->presenter->detail($session->refresh(), $request->user()),
        ], __('app.consultation.review_submitted'), 201);
    }

    public function dispute(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:128'],
            'details' => ['nullable', 'string', 'max:2000'],
        ]);
        $session = $this->findSession($uuid);
        $dispute = $this->consultations->dispute($request->user(), $session, $data['reason'], $data['details'] ?? null);

        return $this->success([
            'dispute' => $this->presenter->disputeItem($dispute),
            'consultation' => $this->presenter->detail($session->refresh(), $request->user()),
        ], __('app.consultation.dispute_opened'), 201);
    }

    public function messages(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate([
            'before_id' => ['nullable', 'integer', 'min:1'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $session = $this->findSession($uuid);
        $this->chat->assertParticipant($request->user(), $session);

        return $this->success($this->chat->history(
            $session, $data['before_id'] ?? null, $data['limit'] ?? 50, self::DOWNLOAD_ROUTE,
        ));
    }

    public function storeMessage(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:4000'],
            'client_uuid' => ['nullable', 'uuid'],
        ]);
        $session = $this->findSession($uuid);
        $message = $this->chat->sendMessage($request->user(), $session, $data['body'], $data['client_uuid'] ?? null);

        return $this->success(
            ['message' => $this->presenter->message($message, self::DOWNLOAD_ROUTE)],
            null, 201,
        );
    }

    public function markRead(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate(['up_to_message_id' => ['nullable', 'integer', 'min:1']]);
        $session = $this->findSession($uuid);

        return $this->success([
            'updated' => $this->chat->markRead($request->user(), $session, $data['up_to_message_id'] ?? null),
        ]);
    }

    public function markDelivered(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate(['up_to_message_id' => ['nullable', 'integer', 'min:1']]);
        $session = $this->findSession($uuid);

        return $this->success([
            'updated' => $this->chat->markDelivered($request->user(), $session, $data['up_to_message_id'] ?? null),
        ]);
    }

    public function storeAttachment(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate([
            'attachment' => ['required', 'file'],
            'client_uuid' => ['nullable', 'uuid'],
            'body' => ['nullable', 'string', 'max:4000'],
        ]);
        $session = $this->findSession($uuid);
        $message = $this->chat->sendAttachment(
            $request->user(), $session, $request->file('attachment'),
            $data['client_uuid'] ?? null, $data['body'] ?? null,
        );

        return $this->success(
            ['message' => $this->presenter->message($message, self::DOWNLOAD_ROUTE)],
            null, 201,
        );
    }

    public function downloadAttachment(Request $request, string $uuid, int $attachment): StreamedResponse
    {
        $session = $this->findSession($uuid);
        $user = $request->user();
        $isParticipant = $this->chat->isParticipant($user, $session);
        abort_unless($isParticipant || $user->hasPermission('consultations.messages.view'), 403);

        $record = ChatAttachment::query()
            ->whereKey($attachment)
            ->whereHas('message', fn ($q) => $q->where('consultation_session_id', $session->id))
            ->firstOrFail();

        if (! $isParticipant) {
            $this->audit->log('consultation.attachment_downloaded', $session, null, [
                'attachment_id' => $record->id, 'via' => 'api',
            ], $user);
        }

        $disk = config('filesystems.disks.'.$record->disk) ? $record->disk : ChatService::DISK;
        abort_unless(Storage::disk($disk)->exists($record->path), 404);

        return Storage::disk($disk)->download($record->path, $record->original_name);
    }

    public function rtcToken(Request $request, string $uuid): JsonResponse
    {
        $session = $this->findSession($uuid);

        return $this->success($this->rtcTokens->issueToken($request->user(), $session));
    }

    public function callEvent(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate([
            'event_type' => ['required', 'string', 'max:64'],
            'client_event_id' => ['nullable', 'string', 'max:128'],
            'payload' => ['nullable', 'array'],
        ]);
        $session = $this->findSession($uuid);
        $event = $this->callEvents->recordClientEvent(
            $request->user(), $session, $data['event_type'],
            $data['payload'] ?? [], $data['client_event_id'] ?? null,
        );

        return $this->success(
            ['id' => $event->id, 'event_type' => $event->event_type, 'recorded' => true],
            null, 201,
        );
    }

    private function transition(Request $request, string $uuid, callable $work, string $messageKey): JsonResponse
    {
        $session = $work($this->findSession($uuid));

        return $this->success(
            $this->presenter->detail($session, $request->user()),
            __('app.consultation.'.$messageKey),
        );
    }
}
