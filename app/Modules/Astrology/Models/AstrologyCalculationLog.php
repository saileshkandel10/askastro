<?php

namespace App\Modules\Astrology\Models;

use Illuminate\Database\Eloquent\Model;

/** API usage + failed-calculation log (admin astrology panel). */
class AstrologyCalculationLog extends Model
{
    protected $fillable = [
        'user_id', 'provider', 'operation', 'status', 'input_hash', 'error', 'duration_ms',
    ];

    protected function casts(): array
    {
        return ['duration_ms' => 'integer'];
    }
}
