<?php

namespace App\Modules\Ai\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AiSubscription extends Model
{
    protected $fillable = [
        'uuid', 'user_id', 'plan_id', 'starts_at', 'ends_at', 'status',
        'price_snapshot_paisa', 'currency', 'payment_reference', 'journal_entry_id',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'price_snapshot_paisa' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (AiSubscription $subscription) {
            $subscription->uuid ??= (string) Str::uuid();
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(AiSubscriptionPlan::class, 'plan_id');
    }

    public function isCurrentlyActive(): bool
    {
        return $this->status === 'active'
            && $this->starts_at->lte(now())
            && $this->ends_at->gt(now());
    }

    /** @return array<string, mixed> */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'plan' => $this->plan?->toPublicArray(),
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'status' => $this->isCurrentlyActive() ? 'active' : ($this->status === 'active' ? 'expired' : $this->status),
            'price_snapshot_paisa' => (int) $this->price_snapshot_paisa,
            'currency' => $this->currency,
            'payment_reference' => $this->payment_reference,
        ];
    }
}
