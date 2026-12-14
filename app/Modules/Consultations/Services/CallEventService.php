<?php

namespace App\Modules\Consultations\Services;

use App\Models\User;
use App\Modules\Consultations\Models\CallEvent;
use App\Modules\Consultations\Models\CallSession;
use App\Modules\Consultations\Models\ConsultationSession;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Call telemetry: client-reported connection events and provider
 * webhooks, recorded idempotently in call_events. These records are
 * observability/presence input only — they NEVER drive billing
 * (ConsultationBillingService + heartbeats are the billing truth).
 */
class CallEventService
{
    /** Client event types accepted from the workspace. */
    public const CLIENT_EVENTS = [
        'joined', 'left', 'mute', 'unmute',
        'camera_on', 'camera_off', 'reconnecting', 'reconnected',
    ];

    public function __construct(private readonly ChatService $chat) {}

    /**
     * Record a client connection event (idempotent on $clientEventId)
     * and reflect it on the participant + call session rows.
     *
     * @param  array<string, mixed>  $payload
     */
    public function recordClientEvent(User $user, ConsultationSession $session, string $eventType, array $payload = [], ?string $clientEventId = null): CallEvent
    {
        $this->chat->assertParticipant($user, $session);

        if (! in_array($eventType, self::CLIENT_EVENTS, true)) {
            throw ValidationException::withMessages([
                'event_type' => __('app.consultation.call_event_invalid'),
            ]);
        }

        $callSession = $this->ensureCallSession($session);
        $idempotencyKey = $clientEventId !== null && $clientEventId !== ''
            ? 'client:'.$session->id.':'.$user->id.':'.$clientEventId
            : null;

        $event = $idempotencyKey !== null
            ? CallEvent::query()->firstOrCreate(
                ['idempotency_key' => $idempotencyKey],
                [
                    'call_session_id' => $callSession?->id,
                    'consultation_session_id' => $session->id,
                    'source' => 'client',
                    'event_type' => $eventType,
                    'payload' => $payload + ['user_id' => $user->id],
                ],
            )
            : CallEvent::create([
                'call_session_id' => $callSession?->id,
                'consultation_session_id' => $session->id,
                'source' => 'client',
                'event_type' => $eventType,
                'payload' => $payload + ['user_id' => $user->id],
                'idempotency_key' => null,
            ]);

        if ($event->wasRecentlyCreated) {
            $this->applyToPresence($user, $session, $callSession, $eventType);
        }

        return $event;
    }

    /**
     * Record a verified provider webhook. Idempotent by the provider
     * event id (Agora noticeId / id). Returns null when the channel
     * does not map to a known session (acknowledged, logged, not
     * retried — call_events requires a session).
     *
     * @param  array<string, mixed>  $payload  decoded JSON body
     */
    public function recordWebhook(array $payload): ?CallEvent
    {
        $channel = $payload['payload']['channelName']
            ?? $payload['channelName']
            ?? $payload['payload']['channel_name']
            ?? null;
        $session = $channel !== null
            ? ConsultationSession::query()->where('channel_name', $channel)->first()
            : null;

        if ($session === null) {
            Log::warning('Agora webhook for unknown channel ignored', [
                'channel' => $channel,
                'event_type' => $payload['eventType'] ?? $payload['event_type'] ?? null,
            ]);

            return null;
        }

        $providerEventId = $payload['noticeId'] ?? $payload['id'] ?? $payload['eventId'] ?? null;
        $eventType = 'webhook.'.($payload['eventType'] ?? $payload['event_type'] ?? 'unknown');
        $callSession = $this->ensureCallSession($session);

        $attributes = [
            'call_session_id' => $callSession?->id,
            'consultation_session_id' => $session->id,
            'source' => 'provider',
            'event_type' => (string) $eventType,
            'payload' => $payload,
        ];

        return $providerEventId !== null && $providerEventId !== ''
            ? CallEvent::query()->firstOrCreate(
                ['idempotency_key' => 'agora-webhook:'.$providerEventId],
                $attributes,
            )
            : CallEvent::create($attributes + ['idempotency_key' => null]);
    }

    private function ensureCallSession(ConsultationSession $session): ?CallSession
    {
        $session->loadMissing('request');
        if (! in_array($session->request?->type, ['audio', 'video'], true)) {
            return null;
        }

        return CallSession::query()->firstOrCreate(
            ['consultation_session_id' => $session->id, 'provider' => 'agora'],
            ['channel_name' => $session->channel_name, 'status' => 'pending'],
        );
    }

    private function applyToPresence(User $user, ConsultationSession $session, ?CallSession $callSession, string $eventType): void
    {
        $now = now();
        $participant = $session->participants()->where('user_id', $user->id)->first();

        match ($eventType) {
            'joined', 'reconnected' => $participant?->forceFill([
                'connection_status' => 'connected',
                'joined_at' => $participant->joined_at ?? $now,
                'left_at' => null,
                'last_seen_at' => $now,
            ])->save(),
            'left' => $participant?->forceFill([
                'connection_status' => 'left',
                'left_at' => $now,
                'last_seen_at' => $now,
            ])->save(),
            'reconnecting' => $participant?->forceFill([
                'connection_status' => 'disconnected',
                'last_seen_at' => $now,
            ])->save(),
            default => $participant?->forceFill(['last_seen_at' => $now])->save(),
        };

        if ($callSession !== null && $eventType === 'joined' && $callSession->status === 'pending') {
            $callSession->forceFill([
                'status' => 'active',
                'started_at' => $callSession->started_at ?? $now,
            ])->save();
        }
    }
}
