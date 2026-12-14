<?php

namespace App\Modules\Consultations\Events;

use App\Modules\Consultations\Models\ConsultationSession;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Customer funds (held remainder + available + promo) dropped below the
 * low-balance warning threshold. Fired once per threshold crossing.
 * Channel: private-consultation.{sessionUuid}
 */
class LowBalanceWarning implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public readonly ConsultationSession $session,
        public readonly int $remainingPaisa,
        public readonly int $thresholdPaisa,
    ) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('consultation.'.$this->session->uuid)];
    }

    public function broadcastAs(): string
    {
        return 'consultation.low-balance';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'session_uuid' => $this->session->uuid,
            'remaining_paisa' => $this->remainingPaisa,
            'threshold_paisa' => $this->thresholdPaisa,
            'rate_paisa_per_minute' => $this->session->rate_paisa_per_minute,
            'currency' => $this->session->currency,
        ];
    }
}
