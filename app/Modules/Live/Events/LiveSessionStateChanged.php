<?php

namespace App\Modules\Live\Events;

use App\Modules\Live\Models\LiveSession;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/** Live session went live / ended / was cancelled. Clients also poll state, so this is best-effort. */
class LiveSessionStateChanged implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    public bool $afterCommit = true;

    public function __construct(public readonly LiveSession $session) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('live.'.$this->session->id)];
    }

    public function broadcastAs(): string
    {
        return 'live.state-changed';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'live_session_id' => $this->session->id,
            'status' => $this->session->status,
            'started_at' => $this->session->started_at?->toIso8601String(),
            'ended_at' => $this->session->ended_at?->toIso8601String(),
        ];
    }
}
