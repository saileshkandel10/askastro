<?php

namespace App\Modules\Consultations\Events;

use App\Modules\Consultations\Models\ConsultationSession;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Broadcast on every consultation state transition.
 * Channel: private-consultation.{sessionUuid}
 * (channel authorization is registered by the realtime part).
 */
class ConsultationStateChanged implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public readonly ConsultationSession $session,
        public readonly ?string $fromState = null,
    ) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('consultation.'.$this->session->uuid)];
    }

    public function broadcastAs(): string
    {
        return 'consultation.state-changed';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        $request = $this->session->request;

        return [
            'session_uuid' => $this->session->uuid,
            'request_uuid' => $request?->uuid,
            'state' => $this->session->state,
            'from_state' => $this->fromState,
            'type' => $request?->type,
            'mode' => $request?->mode,
            'customer_id' => $this->session->customer_id,
            'astrologer_profile_id' => $this->session->astrologer_profile_id,
            'end_reason' => $this->session->end_reason,
            'billed_seconds' => $this->session->billed_seconds,
            'gross_paisa' => $this->session->gross_paisa,
            'currency' => $this->session->currency,
        ];
    }
}
