<?php

namespace App\Modules\Astrologers\Models;

use Database\Factories\PricingSnapshotFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class PricingSnapshot extends Model
{
    /** @use HasFactory<PricingSnapshotFactory> */
    use HasFactory;

    protected $fillable = ['astrologer_profile_id', 'service', 'rate_paisa', 'currency', 'commission_percent', 'resolved_scope', 'provenance', 'subject_type', 'subject_id'];

    protected function casts(): array
    {
        return ['rate_paisa' => 'integer', 'commission_percent' => 'float', 'provenance' => 'array'];
    }

    protected static function newFactory(): PricingSnapshotFactory
    {
        return PricingSnapshotFactory::new();
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(AstrologerProfile::class, 'astrologer_profile_id');
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Pricing snapshots are immutable.'));
        static::deleting(fn () => throw new \LogicException('Pricing snapshots are immutable.'));
    }
}
