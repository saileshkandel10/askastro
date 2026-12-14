<?php

namespace App\Modules\Consultations\Events;

use App\Modules\Consultations\Models\ConsultationSession;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Sent to the astrologer's personal channel when an instant / free-intro
 * request arrives (and when a scheduled session enters its start window
 * still awaiting acceptance).
 * Channel: private-App.Models.User.{astrologerUserId} (already authorized
 * in routes/channels.php).
 */
class IncomingConsultationRequest implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public readonly ConsultationSession $session,
        public readonly int $astrologerUserId,
    ) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('App.Models.User.'.$this->astrologerUserId)];
    }

    public function broadcastAs(): string
    {
        return 'consultation.incoming-request';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        $request = $this->session->request;

        return [
            'session_uuid' => $this->session->uuid,
            'request_uuid' => $request?->uuid,
            'state' => $this->session->state,
            'type' => $request?->type,
            'mode' => $request?->mode,
            'customer_id' => $this->session->customer_id,
            'customer_name' => $this->session->customer?->name,
            'message' => $request?->message,
            'rate_paisa_per_minute' => $this->session->rate_paisa_per_minute,
            'currency' => $this->session->currency,
            'expires_at' => $request?->expires_at?->toIso8601String(),
            'scheduled_at' => $request?->scheduled_at?->toIso8601String(),
        ];
    }
}
