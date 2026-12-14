<?php

namespace App\Modules\Finance\Models;

use Database\Factories\PaymentRefundFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PaymentRefund extends Model
{
    use HasFactory;

    protected $fillable = ['uuid', 'payment_id', 'amount_paisa', 'currency', 'status', 'method', 'provider_reference', 'reason', 'journal_entry_id', 'requested_by', 'processed_by', 'processed_at', 'idempotency_key', 'metadata'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'processed_at' => 'datetime', 'metadata' => 'array'];
    }

    protected static function newFactory(): PaymentRefundFactory
    {
        return PaymentRefundFactory::new();
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }
}
