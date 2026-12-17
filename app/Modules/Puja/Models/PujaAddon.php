<?php

namespace App\Modules\Puja\Models;

use Illuminate\Database\Eloquent\Model;

class PujaAddon extends Model
{
    protected $fillable = ['service_id', 'name_en', 'name_ne', 'name_hi', 'description_en', 'description_ne', 'description_hi', 'price_paisa', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['price_paisa' => 'integer', 'is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function service()
    {
        return $this->belongsTo(PujaService::class, 'service_id');
    }

    public function localizedName(?string $locale = null): string
    {
        $l = $locale ?: app()->getLocale();

        return $this->{'name_'.$l} ?: $this->name_en;
    }

    public function localizedDescription(?string $locale = null): ?string
    {
        $l = $locale ?: app()->getLocale();

        return $this->{'description_'.$l} ?: $this->description_en;
    }
}
