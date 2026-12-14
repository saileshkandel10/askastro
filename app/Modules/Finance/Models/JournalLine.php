<?php

namespace App\Modules\Finance\Models;

use Database\Factories\JournalLineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class JournalLine extends Model
{
    use HasFactory;

    const UPDATED_AT = null;

    protected $fillable = ['journal_entry_id', 'ledger_account_id', 'wallet_id', 'bucket', 'debit_paisa', 'credit_paisa', 'memo'];

    protected function casts(): array
    {
        return ['debit_paisa' => 'integer', 'credit_paisa' => 'integer'];
    }

    protected static function newFactory(): JournalLineFactory
    {
        return JournalLineFactory::new();
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Immutable financial record.'));
        static::deleting(fn () => throw new \LogicException('Immutable financial record.'));
    }

    public function entry()
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function account()
    {
        return $this->belongsTo(LedgerAccount::class, 'ledger_account_id');
    }

    public function wallet()
    {
        return $this->belongsTo(Wallet::class);
    }
}
