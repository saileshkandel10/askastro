<?php

namespace App\Modules\Stories\Models;

use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Story extends Model
{
    public const MEDIA_TYPES = ['photo', 'video'];

    public const STATUSES = ['pending', 'approved', 'rejected', 'removed'];

    public const REACTIONS = ['like', 'heart', 'pray'];

    protected $fillable = [
        'astrologer_profile_id', 'user_id', 'media_type', 'media_disk',
        'media_path', 'thumbnail_path', 'caption', 'status',
        'moderated_by', 'moderation_reason', 'moderated_at',
        'expires_at', 'view_count',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'moderated_at' => 'datetime',
            'view_count' => 'integer',
        ];
    }

    public function astrologerProfile(): BelongsTo
    {
        return $this->belongsTo(AstrologerProfile::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderated_by');
    }

    public function views(): HasMany
    {
        return $this->hasMany(StoryView::class);
    }

    public function reactions(): HasMany
    {
        return $this->hasMany(StoryReaction::class);
    }

    /** Public = approved, unexpired, and astrologer still approved+active+visible. */
    public function scopePublic(Builder $query): Builder
    {
        return $query->where('status', 'approved')
            ->whereNotNull('expires_at')
            ->where('expires_at', '>', now())
            ->whereHas('astrologerProfile', fn (Builder $q) => $q->public());
    }

    public function isPublic(): bool
    {
        return $this->status === 'approved'
            && $this->expires_at !== null
            && $this->expires_at->isFuture()
            && ($this->astrologerProfile?->isPublic() ?? false);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function mediaUrl(): string
    {
        return Storage::disk($this->media_disk ?: 'public')->url($this->media_path);
    }

    public function thumbnailUrl(): ?string
    {
        return $this->thumbnail_path
            ? Storage::disk($this->media_disk ?: 'public')->url($this->thumbnail_path)
            : null;
    }
}
