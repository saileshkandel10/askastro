<?php

namespace App\Modules\Ai\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiSubscriptionPlan extends Model
{
    protected $fillable = [
        'name', 'slug', 'description', 'price_paisa', 'currency',
        'duration_days', 'daily_allowance', 'total_allowance',
        'premium', 'active', 'sort',
    ];

    protected function casts(): array
    {
        return [
            'premium' => 'boolean',
            'active' => 'boolean',
            'price_paisa' => 'integer',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(AiSubscription::class, 'plan_id');
    }

    /** @return array<string, mixed> */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'price_paisa' => (int) $this->price_paisa,
            'currency' => $this->currency,
            'duration_days' => (int) $this->duration_days,
            'daily_allowance' => $this->daily_allowance,
            'total_allowance' => $this->total_allowance,
            'premium' => (bool) $this->premium,
            'active' => (bool) $this->active,
            'sort' => (int) $this->sort,
        ];
    }
}
