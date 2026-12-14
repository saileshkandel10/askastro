<?php

namespace App\Modules\Finance\Models;

use Database\Factories\AstrologerPayoutMethodFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AstrologerPayoutMethod extends Model
{
    use HasFactory;

    protected $fillable = ['user_id', 'type', 'account_name', 'account_number', 'bank_name', 'branch', 'is_default', 'is_active'];

    protected function casts(): array
    {
        return ['account_number' => 'encrypted', 'is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    protected static function newFactory(): AstrologerPayoutMethodFactory
    {
        return AstrologerPayoutMethodFactory::new();
    }

    protected $hidden = ['account_number'];

    public function maskedAccount(): string
    {
        $v = (string) $this->account_number;

        return strlen($v) <= 4 ? '****' : '****'.substr($v, -4);
    }
}
