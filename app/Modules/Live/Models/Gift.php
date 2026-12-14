<?php

namespace App\Modules\Live\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Gift extends Model
{
    public const ANIMATIONS = ['float', 'burst', 'rise', 'glow'];

    protected $fillable = [
        'slug', 'name_en', 'name_ne', 'name_hi', 'icon', 'color',
        'price_paisa', 'animation', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'price_paisa' => 'integer', 'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(GiftTransaction::class);
    }

    public function localizedName(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $locale = in_array($locale, ['en', 'ne', 'hi'], true) ? $locale : 'en';

        return $this->{'name_'.$locale} ?: $this->name_en;
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('price_paisa');
    }
}
