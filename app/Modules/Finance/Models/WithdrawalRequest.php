<?php

namespace App\Modules\Finance\Models;

use App\Models\User;
use Database\Factories\WithdrawalRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WithdrawalRequest extends Model
{
    use HasFactory;

    protected $fillable = ['uuid', 'user_id', 'wallet_id', 'payout_method_id', 'amount_paisa', 'currency', 'status', 'reason', 'reviewed_by', 'reviewed_at', 'idempotency_key', 'journal_entry_id', 'metadata'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'reviewed_at' => 'datetime', 'metadata' => 'array'];
    }

    protected static function newFactory(): WithdrawalRequestFactory
    {
        return WithdrawalRequestFactory::new();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function wallet()
    {
        return $this->belongsTo(Wallet::class);
    }

    public function payoutMethod()
    {
        return $this->belongsTo(AstrologerPayoutMethod::class, 'payout_method_id');
    }

    public function payout()
    {
        return $this->hasOne(PayoutTransaction::class);
    }
}
