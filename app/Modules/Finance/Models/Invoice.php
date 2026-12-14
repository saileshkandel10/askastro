<?php

namespace App\Modules\Finance\Models;

use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    use HasFactory;

    protected $fillable = ['number', 'user_id', 'payment_id', 'subtotal_paisa', 'tax_paisa', 'total_paisa', 'currency', 'status', 'snapshot', 'issued_at'];

    protected function casts(): array
    {
        return ['subtotal_paisa' => 'integer', 'tax_paisa' => 'integer', 'total_paisa' => 'integer', 'snapshot' => 'array', 'issued_at' => 'datetime'];
    }

    protected static function newFactory(): InvoiceFactory
    {
        return InvoiceFactory::new();
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }
}
