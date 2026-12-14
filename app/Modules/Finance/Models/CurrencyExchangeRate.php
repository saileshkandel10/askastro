<?php

namespace App\Modules\Finance\Models;

use Database\Factories\CurrencyExchangeRateFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CurrencyExchangeRate extends Model
{
    use HasFactory;

    protected $fillable = ['base_currency', 'quote_currency', 'rate', 'effective_at', 'source', 'created_by'];

    protected function casts(): array
    {
        return ['effective_at' => 'datetime'];
    }

    protected static function newFactory(): CurrencyExchangeRateFactory
    {
        return CurrencyExchangeRateFactory::new();
    }
}
