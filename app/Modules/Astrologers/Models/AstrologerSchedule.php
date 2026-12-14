<?php

namespace App\Modules\Astrologers\Models;

use Database\Factories\AstrologerScheduleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AstrologerSchedule extends Model
{
    /** @use HasFactory<AstrologerScheduleFactory> */
    use HasFactory;

    protected $fillable = ['astrologer_profile_id', 'slot_duration_minutes', 'buffer_minutes', 'minimum_notice_minutes', 'max_advance_days'];

    protected function casts(): array
    {
        return ['slot_duration_minutes' => 'integer', 'buffer_minutes' => 'integer', 'minimum_notice_minutes' => 'integer', 'max_advance_days' => 'integer'];
    }

    protected static function newFactory(): AstrologerScheduleFactory
    {
        return AstrologerScheduleFactory::new();
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(AstrologerProfile::class, 'astrologer_profile_id');
    }
}
