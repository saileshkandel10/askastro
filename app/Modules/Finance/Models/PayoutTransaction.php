<?php

namespace App\Modules\Finance\Models;

use Database\Factories\PayoutTransactionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PayoutTransaction extends Model
{
    use HasFactory;

    protected $fillable = ['withdrawal_request_id', 'amount_paisa', 'currency', 'method', 'reference', 'journal_entry_id', 'recorded_by', 'paid_at', 'metadata'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'paid_at' => 'datetime', 'metadata' => 'array'];
    }

    protected static function newFactory(): PayoutTransactionFactory
    {
        return PayoutTransactionFactory::new();
    }

    public function withdrawal()
    {
        return $this->belongsTo(WithdrawalRequest::class, 'withdrawal_request_id');
    }
}
