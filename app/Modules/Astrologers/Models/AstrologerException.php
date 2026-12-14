<?php

namespace App\Modules\Astrologers\Models;

use Database\Factories\AstrologerExceptionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AstrologerException extends Model
{
    /** @use HasFactory<AstrologerExceptionFactory> */
    use HasFactory;

    protected $fillable = ['astrologer_profile_id', 'date', 'type', 'start_time', 'end_time', 'timezone', 'reason'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    protected static function newFactory(): AstrologerExceptionFactory
    {
        return AstrologerExceptionFactory::new();
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(AstrologerProfile::class, 'astrologer_profile_id');
    }
}
