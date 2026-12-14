<?php

namespace App\Modules\Finance\Models;

use Database\Factories\AstrologerEarningFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AstrologerEarning extends Model
{
    use HasFactory;

    protected $fillable = ['uuid', 'astrologer_profile_id', 'wallet_id', 'reference_type', 'reference_id', 'service', 'gross_paisa', 'commission_paisa', 'net_paisa', 'currency', 'status', 'available_at', 'settled_at', 'journal_entry_id', 'idempotency_key', 'metadata'];

    protected function casts(): array
    {
        return ['gross_paisa' => 'integer', 'commission_paisa' => 'integer', 'net_paisa' => 'integer', 'available_at' => 'datetime', 'settled_at' => 'datetime', 'metadata' => 'array'];
    }

    protected static function newFactory(): AstrologerEarningFactory
    {
        return AstrologerEarningFactory::new();
    }

    public function wallet()
    {
        return $this->belongsTo(Wallet::class);
    }
}
