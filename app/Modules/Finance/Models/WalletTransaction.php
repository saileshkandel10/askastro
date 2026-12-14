<?php

namespace App\Modules\Finance\Models;

use Database\Factories\WalletTransactionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WalletTransaction extends Model
{
    use HasFactory;

    const UPDATED_AT = null;

    protected $fillable = ['uuid', 'wallet_id', 'journal_entry_id', 'type', 'bucket', 'direction', 'amount_paisa', 'balance_after_paisa', 'currency', 'reference_type', 'reference_id', 'idempotency_key', 'description', 'metadata'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'balance_after_paisa' => 'integer', 'metadata' => 'array'];
    }

    protected static function newFactory(): WalletTransactionFactory
    {
        return WalletTransactionFactory::new();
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
