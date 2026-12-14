<?php

namespace App\Modules\Finance\Models;

use Database\Factories\CoinPackageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CoinPackage extends Model
{
    use HasFactory;

    protected $fillable = ['slug', 'name_en', 'name_ne', 'name_hi', 'price_paisa', 'currency', 'coins', 'bonus_coins', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['price_paisa' => 'integer', 'coins' => 'integer', 'bonus_coins' => 'integer', 'is_active' => 'boolean'];
    }

    protected static function newFactory(): CoinPackageFactory
    {
        return CoinPackageFactory::new();
    }

    public function localizedName(?string $l = null): string
    {
        $l = $l ?: app()->getLocale();

        return $this->{'name_'.$l} ?: $this->name_en;
    }
}
