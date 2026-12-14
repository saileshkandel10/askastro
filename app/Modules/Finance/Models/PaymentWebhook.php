<?php

namespace App\Modules\Finance\Models;

use Database\Factories\PaymentWebhookFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PaymentWebhook extends Model
{
    use HasFactory;

    protected $fillable = ['provider', 'event_id', 'event_type', 'payment_id', 'signature_valid', 'payload', 'processed_at', 'processing_result'];

    protected function casts(): array
    {
        return ['signature_valid' => 'boolean', 'payload' => 'array', 'processed_at' => 'datetime'];
    }

    protected static function newFactory(): PaymentWebhookFactory
    {
        return PaymentWebhookFactory::new();
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }
}
