<?php

namespace App\Modules\Consultations\Models;

use App\Modules\Finance\Models\JournalEntry;
use App\Modules\Finance\Models\WalletHold;
use Database\Factories\SessionBillingLogFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SessionBillingLog extends Model
{
    /** @use HasFactory<SessionBillingLogFactory> */
    use HasFactory;

    protected $fillable = ['consultation_session_id', 'period_index', 'period_start', 'period_end', 'seconds', 'rate_paisa_per_minute', 'amount_paisa', 'status', 'journal_entry_id', 'wallet_hold_id', 'metadata'];

    protected function casts(): array
    {
        return ['period_start' => 'datetime', 'period_end' => 'datetime', 'period_index' => 'integer', 'seconds' => 'integer', 'rate_paisa_per_minute' => 'integer', 'amount_paisa' => 'integer', 'metadata' => 'array'];
    }

    protected static function newFactory(): SessionBillingLogFactory
    {
        return SessionBillingLogFactory::new();
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(ConsultationSession::class, 'consultation_session_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function walletHold(): BelongsTo
    {
        return $this->belongsTo(WalletHold::class);
    }
}
