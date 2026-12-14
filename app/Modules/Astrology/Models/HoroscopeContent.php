<?php

namespace App\Modules\Astrology\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Editorial horoscope content (admin-managed, en/ne/hi). Clearly
 * distinguished from calculated astrological results everywhere it is
 * shown; never seeded with fabricated predictions.
 */
class HoroscopeContent extends Model
{
    public const PERIODS = ['daily', 'weekly', 'monthly', 'yearly'];

    protected $fillable = [
        'period', 'sign', 'locale', 'title', 'body',
        'starts_on', 'ends_on', 'is_published', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date:Y-m-d',
            'ends_on' => 'date:Y-m-d',
            'is_published' => 'boolean',
        ];
    }

    /** @return array<string, mixed> */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'period' => $this->period,
            'sign' => $this->sign,
            'locale' => $this->locale,
            'title' => $this->title,
            'body' => $this->body,
            'starts_on' => $this->starts_on->format('Y-m-d'),
            'ends_on' => $this->ends_on->format('Y-m-d'),
            'is_published' => (bool) $this->is_published,
            'editorial' => true,
            'calculated' => false,
        ];
    }
}
