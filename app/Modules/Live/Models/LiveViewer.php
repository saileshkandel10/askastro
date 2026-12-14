<?php

namespace App\Modules\Live\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LiveViewer extends Model
{
    protected $fillable = [
        'live_session_id', 'user_id', 'guest_token',
        'joined_at', 'last_heartbeat_at', 'left_at',
    ];

    protected function casts(): array
    {
        return [
            'joined_at' => 'datetime', 'last_heartbeat_at' => 'datetime',
            'left_at' => 'datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(LiveSession::class, 'live_session_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
