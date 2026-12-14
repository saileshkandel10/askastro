<?php

namespace App\Modules\Astrologers\Models;

use App\Models\User;
use App\Modules\Platform\Models\Country;
use Database\Factories\AstrologerProfileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AstrologerProfile extends Model
{
    /** @use HasFactory<AstrologerProfileFactory> */
    use HasFactory;

    public const STATUSES = ['draft', 'pending', 'corrections_requested', 'approved', 'rejected', 'suspended'];

    public const SERVICES = ['chat', 'audio', 'video'];

    protected $fillable = ['user_id', 'slug', 'display_name', 'headline', 'bio', 'experience_years', 'qualifications', 'timezone', 'country_id', 'status', 'is_active', 'is_visible', 'online_status', 'last_seen_at', 'profile_completion', 'agreement_accepted_at', 'agreement_version', 'payout_method', 'payout_account_name', 'payout_account_number', 'payout_bank_name', 'payout_branch', 'rating_average', 'rating_count', 'submitted_at', 'approved_at', 'review_notes'];

    protected $hidden = ['payout_account_number'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean', 'is_visible' => 'boolean', 'experience_years' => 'integer',
            'profile_completion' => 'integer', 'rating_average' => 'float', 'rating_count' => 'integer',
            'last_seen_at' => 'datetime', 'agreement_accepted_at' => 'datetime', 'submitted_at' => 'datetime', 'approved_at' => 'datetime',
            'payout_account_number' => 'encrypted',
        ];
    }

    protected static function newFactory(): AstrologerProfileFactory
    {
        return AstrologerProfileFactory::new();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(AstrologerDocument::class);
    }

    public function specializations(): BelongsToMany
    {
        return $this->belongsToMany(Specialization::class, 'astrologer_specializations');
    }

    public function languages(): HasMany
    {
        return $this->hasMany(AstrologerLanguage::class);
    }

    public function pricing(): HasMany
    {
        return $this->hasMany(AstrologerPricing::class);
    }

    public function availability(): HasMany
    {
        return $this->hasMany(AstrologerAvailability::class);
    }

    public function exceptions(): HasMany
    {
        return $this->hasMany(AstrologerException::class);
    }

    public function schedule(): HasOne
    {
        return $this->hasOne(AstrologerSchedule::class);
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(AstrologerStatusLog::class)->latest();
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(AstrologerReview::class);
    }

    public function publishedReviews(): HasMany
    {
        return $this->reviews()->where('status', 'published');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(SlotReservation::class);
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(AstrologerFavorite::class);
    }

    public function scopePublic($q)
    {
        return $q->where('status', 'approved')->where('is_active', true)->where('is_visible', true);
    }

    public function isPublic(): bool
    {
        return $this->status === 'approved' && $this->is_active && $this->is_visible;
    }

    public function maskedPayoutAccount(): ?string
    {
        $v = $this->payout_account_number;
        if (! $v) {
            return null;
        }

        return strlen($v) <= 4 ? '••••' : '••••'.substr($v, -4);
    }

    public function refreshRatingAggregate(): void
    {
        $agg = $this->publishedReviews()->selectRaw('COUNT(*) c, AVG(rating) a')->first();
        $this->forceFill(['rating_count' => (int) ($agg->c ?? 0), 'rating_average' => round((float) ($agg->a ?? 0), 2)])->save();
    }
}
