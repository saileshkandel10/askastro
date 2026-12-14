<?php

namespace App\Modules\Live\Models;

use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerProfile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LiveSession extends Model
{
    public const SCHEDULED = 'scheduled';

    public const LIVE = 'live';

    public const ENDED = 'ended';

    public const CANCELLED = 'cancelled';

    public const STATUSES = [self::SCHEDULED, self::LIVE, self::ENDED, self::CANCELLED];

    public const REPLAY_VISIBILITIES = ['public', 'followers', 'none'];

    protected $fillable = [
        'uuid', 'astrologer_profile_id', 'user_id', 'title', 'description',
        'category', 'language', 'cover_image', 'channel_name', 'status',
        'scheduled_at', 'started_at', 'ended_at', 'peak_viewers',
        'total_viewers', 'slow_mode_seconds', 'replay_url',
        'replay_visibility', 'recording_provider_id',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime', 'started_at' => 'datetime',
            'ended_at' => 'datetime', 'peak_viewers' => 'integer',
            'total_viewers' => 'integer', 'slow_mode_seconds' => 'integer',
        ];
    }

    public function astrologerProfile(): BelongsTo
    {
        return $this->belongsTo(AstrologerProfile::class);
    }

    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function viewers(): HasMany
    {
        return $this->hasMany(LiveViewer::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(LiveChatMessage::class);
    }

    public function bans(): HasMany
    {
        return $this->hasMany(LiveBan::class);
    }

    public function giftTransactions(): HasMany
    {
        return $this->hasMany(GiftTransaction::class);
    }

    public function isLive(): bool
    {
        return $this->status === self::LIVE;
    }

    public function scopeLiveNow($query)
    {
        return $query->where('status', self::LIVE)->latest('started_at');
    }

    public function scopeUpcoming($query)
    {
        return $query->where('status', self::SCHEDULED)
            ->where(fn ($q) => $q->whereNull('scheduled_at')->orWhere('scheduled_at', '>=', now()->subHours(6)))
            ->orderByRaw('scheduled_at IS NULL, scheduled_at ASC');
    }
}
