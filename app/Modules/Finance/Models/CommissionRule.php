<?php

namespace App\Modules\Finance\Models;

use Database\Factories\CommissionRuleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CommissionRule extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'scope', 'astrologer_profile_id', 'service', 'percent_bps', 'fixed_paisa', 'min_paisa', 'max_paisa', 'priority', 'effective_from', 'effective_until', 'is_active'];

    protected function casts(): array
    {
        return ['percent_bps' => 'integer', 'fixed_paisa' => 'integer', 'min_paisa' => 'integer', 'max_paisa' => 'integer', 'priority' => 'integer', 'effective_from' => 'datetime', 'effective_until' => 'datetime', 'is_active' => 'boolean'];
    }

    protected static function newFactory(): CommissionRuleFactory
    {
        return CommissionRuleFactory::new();
    }
}
