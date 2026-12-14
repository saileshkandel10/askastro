<?php

namespace App\Modules\Live\Events;

use App\Modules\Live\Models\LiveChatMessage;
use App\Modules\Live\Services\LivePresenter;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A live chat message was persisted. Channel: private-live.{id}
 * (auth required; see channels.php snippet in the integration doc).
 * Guests and unconfigured-Reverb clients use the polling endpoint —
 * broadcast is an enhancement, never the source of truth.
 */
class LiveChatMessageSent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    public bool $afterCommit = true;

    public function __construct(public readonly LiveChatMessage $message) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('live.'.$this->message->live_session_id)];
    }

    public function broadcastAs(): string
    {
        return 'live.message-sent';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'live_session_id' => $this->message->live_session_id,
            'message' => app(LivePresenter::class)->message($this->message),
        ];
    }
}
