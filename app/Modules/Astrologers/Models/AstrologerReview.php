<?php

namespace App\Modules\Astrologers\Models;

use App\Models\User;
use Database\Factories\AstrologerReviewFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AstrologerReview extends Model
{
    /** @use HasFactory<AstrologerReviewFactory> */
    use HasFactory;

    protected $fillable = ['astrologer_profile_id', 'customer_id', 'consultation_id', 'rating', 'title', 'body', 'status'];

    protected function casts(): array
    {
        return ['rating' => 'integer'];
    }

    protected static function newFactory(): AstrologerReviewFactory
    {
        return AstrologerReviewFactory::new();
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(AstrologerProfile::class, 'astrologer_profile_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    protected static function booted(): void
    {
        $refresh = function ($r) {
            $r->profile?->refreshRatingAggregate();
        };
        static::saved($refresh);
        static::deleted($refresh);
    }
}
