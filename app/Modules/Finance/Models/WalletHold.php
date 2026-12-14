<?php

namespace App\Modules\Finance\Models;

use Database\Factories\WalletHoldFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WalletHold extends Model
{
    use HasFactory;

    protected $fillable = ['uuid', 'wallet_id', 'reference_type', 'reference_id', 'service', 'available_paisa', 'promo_paisa', 'total_paisa', 'status', 'expires_at', 'captured_at', 'released_at', 'idempotency_key', 'metadata'];

    protected function casts(): array
    {
        return ['available_paisa' => 'integer', 'promo_paisa' => 'integer', 'total_paisa' => 'integer', 'expires_at' => 'datetime', 'captured_at' => 'datetime', 'released_at' => 'datetime', 'metadata' => 'array'];
    }

    protected static function newFactory(): WalletHoldFactory
    {
        return WalletHoldFactory::new();
    }

    public function wallet()
    {
        return $this->belongsTo(Wallet::class);
    }
}
