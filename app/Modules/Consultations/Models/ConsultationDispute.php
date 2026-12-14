<?php

namespace App\Modules\Consultations\Models;

use App\Models\User;
use App\Modules\Finance\Models\JournalEntry;
use Database\Factories\ConsultationDisputeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsultationDispute extends Model
{
    /** @use HasFactory<ConsultationDisputeFactory> */
    use HasFactory;

    protected $fillable = ['consultation_session_id', 'raised_by', 'reason', 'details', 'status', 'resolution', 'refund_paisa', 'journal_entry_id', 'resolved_by', 'resolved_at', 'metadata'];

    protected function casts(): array
    {
        return ['refund_paisa' => 'integer', 'resolved_at' => 'datetime', 'metadata' => 'array'];
    }

    protected static function newFactory(): ConsultationDisputeFactory
    {
        return ConsultationDisputeFactory::new();
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(ConsultationSession::class, 'consultation_session_id');
    }

    public function raisedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'raised_by');
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }
}
