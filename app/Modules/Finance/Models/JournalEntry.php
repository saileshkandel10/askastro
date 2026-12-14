<?php

namespace App\Modules\Finance\Models;

use Database\Factories\JournalEntryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class JournalEntry extends Model
{
    use HasFactory;

    const UPDATED_AT = null;

    protected $fillable = ['uuid', 'reference_type', 'reference_id', 'description', 'currency', 'idempotency_key', 'reversal_of_id', 'posted_at', 'created_by', 'metadata'];

    protected function casts(): array
    {
        return ['posted_at' => 'datetime', 'metadata' => 'array'];
    }

    protected static function newFactory(): JournalEntryFactory
    {
        return JournalEntryFactory::new();
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Immutable financial record.'));
        static::deleting(fn () => throw new \LogicException('Immutable financial record.'));
    }

    public function lines()
    {
        return $this->hasMany(JournalLine::class);
    }

    public function reversalOf()
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }
}
