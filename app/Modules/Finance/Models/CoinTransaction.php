<?php

namespace App\Modules\Finance\Models;

use Database\Factories\CoinTransactionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CoinTransaction extends Model
{
    use HasFactory;

    const UPDATED_AT = null;

    protected $fillable = ['wallet_id', 'coin_package_id', 'payment_id', 'journal_entry_id', 'type', 'coins', 'balance_after', 'value_paisa', 'idempotency_key', 'metadata'];

    protected function casts(): array
    {
        return ['coins' => 'integer', 'balance_after' => 'integer', 'value_paisa' => 'integer', 'metadata' => 'array'];
    }

    protected static function newFactory(): CoinTransactionFactory
    {
        return CoinTransactionFactory::new();
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Immutable financial record.'));
        static::deleting(fn () => throw new \LogicException('Immutable financial record.'));
    }

    public function wallet()
    {
        return $this->belongsTo(Wallet::class);
    }
}
