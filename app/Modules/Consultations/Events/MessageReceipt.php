<?php

namespace App\Modules\Consultations\Events;

use App\Modules\Consultations\Models\ConsultationSession;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Delivered/read receipt: $userId has received (kind=delivered) or read
 * (kind=read) the other party's messages up to $upToMessageId.
 * Channel: private-consultation.{sessionUuid}
 */
class MessageReceipt implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    /** Broadcast only after the surrounding DB transaction commits. */
    public bool $afterCommit = true;

    public function __construct(
        public readonly ConsultationSession $session,
        public readonly int $userId,
        public readonly string $kind,
        public readonly ?int $upToMessageId,
        public readonly int $count,
    ) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('consultation.'.$this->session->uuid)];
    }

    public function broadcastAs(): string
    {
        return 'consultation.message-receipt';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'session_uuid' => $this->session->uuid,
            'user_id' => $this->userId,
            'kind' => $this->kind,
            'up_to_message_id' => $this->upToMessageId,
            'count' => $this->count,
            'at' => now()->toIso8601String(),
        ];
    }
}
