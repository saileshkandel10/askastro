<?php

namespace App\Modules\Consultations\Events;

use App\Modules\Consultations\Models\ChatMessage;
use App\Modules\Consultations\Services\ConsultationPresenter;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A chat message was persisted in a consultation.
 * Channel: private-consultation.{sessionUuid} (participants only; an admin
 * holding consultations.messages.view may also subscribe — see
 * routes/channels.php). Typing indicators are NOT server events: clients
 * whisper `typing` on this private channel via Echo (client events are
 * allowed on private channels), so no typing endpoint exists.
 */
class MessageSent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    /** Broadcast only after the surrounding DB transaction commits. */
    public bool $afterCommit = true;

    public function __construct(public readonly ChatMessage $message) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('consultation.'.$this->message->session->uuid)];
    }

    public function broadcastAs(): string
    {
        return 'consultation.message-sent';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'session_uuid' => $this->message->session->uuid,
            'message' => app(ConsultationPresenter::class)->message($this->message),
        ];
    }
}
