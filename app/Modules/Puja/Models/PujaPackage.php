<?php

namespace App\Modules\Puja\Models;

use Illuminate\Database\Eloquent\Model;

class PujaPackage extends Model
{
    protected $fillable = ['service_id', 'slug', 'name_en', 'name_ne', 'name_hi', 'description_en', 'description_ne', 'description_hi', 'price_paisa', 'duration_minutes', 'materials_en', 'materials_ne', 'materials_hi', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['price_paisa' => 'integer', 'duration_minutes' => 'integer', 'is_active' => 'boolean', 'sort_order' => 'integer'];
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

    public function localizedMaterials(?string $locale = null): ?string
    {
        $l = $locale ?: app()->getLocale();

        return $this->{'materials_'.$l} ?: $this->materials_en;
    }
}
