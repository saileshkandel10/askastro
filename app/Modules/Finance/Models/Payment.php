<?php

namespace App\Modules\Finance\Models;

use App\Models\User;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use HasFactory;

    protected $fillable = ['uuid', 'user_id', 'wallet_id', 'provider', 'purpose', 'coin_package_id', 'amount_paisa', 'currency', 'status', 'provider_reference', 'transaction_uuid', 'idempotency_key', 'manual_reference', 'proof_path', 'failure_reason', 'expires_at', 'verified_at', 'completed_at', 'request_payload', 'response_payload', 'metadata'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'expires_at' => 'datetime', 'verified_at' => 'datetime', 'completed_at' => 'datetime', 'request_payload' => 'array', 'response_payload' => 'array', 'metadata' => 'array'];
    }

    protected static function newFactory(): PaymentFactory
    {
        return PaymentFactory::new();
    }

    protected $hidden = ['proof_path'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function wallet()
    {
        return $this->belongsTo(Wallet::class);
    }

    public function coinPackage()
    {
        return $this->belongsTo(CoinPackage::class);
    }

    public function refunds()
    {
        return $this->hasMany(PaymentRefund::class);
    }

    public function invoice()
    {
        return $this->hasOne(Invoice::class);
    }
}
