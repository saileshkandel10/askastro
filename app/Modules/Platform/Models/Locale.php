<?php

namespace App\Modules\Platform\Models;

use Database\Factories\LocaleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Locale extends Model
{
    /** @use HasFactory<LocaleFactory> */
    use HasFactory;

    protected $fillable = [
        'code', 'name', 'native_name', 'direction', 'is_active', 'is_default', 'sort_order',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_default' => 'boolean', 'sort_order' => 'integer'];
    }

    protected static function newFactory(): LocaleFactory
    {
        return LocaleFactory::new();
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('code');
    }
}
