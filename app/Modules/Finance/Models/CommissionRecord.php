<?php

namespace App\Modules\Finance\Models;

use Database\Factories\CommissionRecordFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CommissionRecord extends Model
{
    use HasFactory;

    const UPDATED_AT = null;

    protected $fillable = ['commission_rule_id', 'astrologer_earning_id', 'astrologer_profile_id', 'service', 'gross_paisa', 'percent_bps', 'commission_paisa', 'net_paisa', 'currency', 'scope_applied', 'snapshot', 'journal_entry_id'];

    protected function casts(): array
    {
        return ['gross_paisa' => 'integer', 'percent_bps' => 'integer', 'commission_paisa' => 'integer', 'net_paisa' => 'integer', 'snapshot' => 'array'];
    }

    protected static function newFactory(): CommissionRecordFactory
    {
        return CommissionRecordFactory::new();
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Immutable financial record.'));
        static::deleting(fn () => throw new \LogicException('Immutable financial record.'));
    }
}
