<?php

namespace App\Modules\Astrologers\Models;

use Database\Factories\AstrologerAvailabilityFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AstrologerAvailability extends Model
{
    /** @use HasFactory<AstrologerAvailabilityFactory> */
    use HasFactory;

    protected $table = 'astrologer_availability';

    protected $fillable = ['astrologer_profile_id', 'weekday', 'start_time', 'end_time', 'timezone', 'is_break'];

    protected function casts(): array
    {
        return ['weekday' => 'integer', 'is_break' => 'boolean'];
    }

    protected static function newFactory(): AstrologerAvailabilityFactory
    {
        return AstrologerAvailabilityFactory::new();
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(AstrologerProfile::class, 'astrologer_profile_id');
    }
}
