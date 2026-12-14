<?php

namespace App\Modules\Astrology\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Saved kundli/matchmaking snapshot: exact inputs + provider + ayanamsa +
 * result JSON, so a report is reproducible and auditable forever.
 */
class AstrologyReport extends Model
{
    protected $fillable = [
        'uuid', 'user_id', 'birth_profile_id', 'second_birth_profile_id', 'type',
        'provider', 'ayanamsa', 'chart_style', 'input_hash', 'input', 'result',
        'price_paisa', 'currency',
    ];

    protected function casts(): array
    {
        return [
            'input' => 'array',
            'result' => 'array',
            'price_paisa' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function birthProfile(): BelongsTo
    {
        return $this->belongsTo(BirthProfile::class);
    }

    /** @return array<string, mixed> */
    public function toPublicArray(): array
    {
        return array_merge($this->result ?? [], [
            'uuid' => $this->uuid,
            'type' => $this->type,
            'provider' => $this->provider,
            'ayanamsa' => $this->ayanamsa,
            'chart_style' => $this->chart_style,
            'input_hash' => $this->input_hash,
            'price_paisa' => $this->price_paisa,
            'currency' => $this->currency,
            'generated_at' => $this->created_at?->toIso8601String(),
        ]);
    }
}
