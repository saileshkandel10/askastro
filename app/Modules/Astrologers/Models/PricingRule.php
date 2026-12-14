<?php

namespace App\Modules\Astrologers\Models;

use App\Modules\Platform\Models\Country;
use Database\Factories\PricingRuleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PricingRule extends Model
{
    /** @use HasFactory<PricingRuleFactory> */
    use HasFactory;

    protected $fillable = ['scope', 'service', 'country_id', 'astrologer_profile_id', 'rate_paisa', 'currency', 'priority', 'starts_at', 'ends_at', 'is_active', 'name'];

    protected function casts(): array
    {
        return ['rate_paisa' => 'integer', 'priority' => 'integer', 'is_active' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    protected static function newFactory(): PricingRuleFactory
    {
        return PricingRuleFactory::new();
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(AstrologerProfile::class, 'astrologer_profile_id');
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }
}
