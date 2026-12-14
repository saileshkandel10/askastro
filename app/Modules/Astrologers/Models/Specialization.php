<?php

namespace App\Modules\Astrologers\Models;

use Database\Factories\SpecializationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Specialization extends Model
{
    /** @use HasFactory<SpecializationFactory> */
    use HasFactory;

    protected $fillable = ['slug', 'name_en', 'name_ne', 'name_hi', 'icon', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'is_active' => 'boolean'];
    }

    protected static function newFactory(): SpecializationFactory
    {
        return SpecializationFactory::new();
    }

    public function astrologers(): BelongsToMany
    {
        return $this->belongsToMany(AstrologerProfile::class, 'astrologer_specializations');
    }

    public function localizedName(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return $this->{'name_'.$locale} ?: $this->name_en;
    }
}
