<?php

namespace App\Modules\Finance\Models;

use App\Models\User;
use Database\Factories\WalletFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Wallet extends Model
{
    use HasFactory;

    protected $fillable = ['user_id', 'type', 'currency', 'available_paisa', 'pending_paisa', 'reserved_paisa', 'promo_paisa', 'coin_balance', 'status', 'version', 'uuid'];

    protected function casts(): array
    {
        return ['available_paisa' => 'integer', 'pending_paisa' => 'integer', 'reserved_paisa' => 'integer', 'promo_paisa' => 'integer', 'coin_balance' => 'integer', 'version' => 'integer'];
    }

    protected static function newFactory(): WalletFactory
    {
        return WalletFactory::new();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function transactions()
    {
        return $this->hasMany(WalletTransaction::class)->latest();
    }

    public function totalPaisa(): int
    {
        return $this->available_paisa + $this->pending_paisa + $this->reserved_paisa + $this->promo_paisa;
    }
}
