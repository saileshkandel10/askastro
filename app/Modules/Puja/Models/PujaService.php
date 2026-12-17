<?php

namespace App\Modules\Puja\Models;

use Illuminate\Database\Eloquent\Model;

class PujaService extends Model
{
    protected $fillable = ['category_id', 'slug', 'name_en', 'name_ne', 'name_hi', 'description_en', 'description_ne', 'description_hi', 'duration_minutes', 'base_price_paisa', 'currency', 'modes', 'materials_en', 'materials_ne', 'materials_hi', 'location_requirements', 'regions', 'cancellation_policy', 'image_path', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['duration_minutes' => 'integer', 'base_price_paisa' => 'integer', 'modes' => 'array', 'regions' => 'array', 'is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function category()
    {
        return $this->belongsTo(PujaCategory::class, 'category_id');
    }

    public function packages()
    {
        return $this->hasMany(PujaPackage::class, 'service_id')->orderBy('sort_order');
    }

    public function addons()
    {
        return $this->hasMany(PujaAddon::class, 'service_id')->orderBy('sort_order');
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
