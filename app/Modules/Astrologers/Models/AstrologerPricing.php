<?php

namespace App\Modules\Astrologers\Models;

use Database\Factories\AstrologerPricingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AstrologerPricing extends Model
{
    /** @use HasFactory<AstrologerPricingFactory> */
    use HasFactory;

    protected $table = 'astrologer_pricing';

    protected $fillable = ['astrologer_profile_id', 'service', 'rate_paisa', 'currency', 'is_active'];

    protected function casts(): array
    {
        return ['rate_paisa' => 'integer', 'is_active' => 'boolean'];
    }

    protected static function newFactory(): AstrologerPricingFactory
    {
        return AstrologerPricingFactory::new();
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(AstrologerProfile::class, 'astrologer_profile_id');
    }
}
