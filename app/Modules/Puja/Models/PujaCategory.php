<?php

namespace App\Modules\Puja\Models;

use Illuminate\Database\Eloquent\Model;

class PujaCategory extends Model
{
    protected $fillable = ['slug', 'name_en', 'name_ne', 'name_hi', 'description_en', 'description_ne', 'description_hi', 'icon', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'is_active' => 'boolean'];
    }

    public function services()
    {
        return $this->hasMany(PujaService::class, 'category_id');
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
