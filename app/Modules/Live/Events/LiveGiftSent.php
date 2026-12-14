<?php

namespace App\Modules\Live\Events;

use App\Modules\Live\Models\GiftTransaction;
use App\Modules\Live\Services\LivePresenter;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/** A gift was sent in a live room (drives the animated overlay). Polling fallback: recent_gifts in the state endpoint. */
class LiveGiftSent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    public bool $afterCommit = true;

    public function __construct(public readonly GiftTransaction $transaction) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('live.'.$this->transaction->live_session_id)];
    }

    public function broadcastAs(): string
    {
        return 'live.gift-sent';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'live_session_id' => $this->transaction->live_session_id,
            'gift' => app(LivePresenter::class)->giftTransaction($this->transaction),
        ];
    }
}
