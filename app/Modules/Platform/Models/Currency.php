<?php

namespace App\Modules\Platform\Models;

use Database\Factories\CurrencyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Currency extends Model
{
    /** @use HasFactory<CurrencyFactory> */
    use HasFactory;

    protected $fillable = ['code', 'name', 'symbol', 'exponent', 'is_active', 'is_default'];

    protected function casts(): array
    {
        return ['exponent' => 'integer', 'is_active' => 'boolean', 'is_default' => 'boolean'];
    }

    protected static function newFactory(): CurrencyFactory
    {
        return CurrencyFactory::new();
    }

    /** Alias: minor-unit exponent (NPR paisa = 2, JPY = 0). */
    public function getMinorUnitAttribute(): int
    {
        return (int) $this->exponent;
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderByDesc('is_default')->orderBy('code');
    }
}
