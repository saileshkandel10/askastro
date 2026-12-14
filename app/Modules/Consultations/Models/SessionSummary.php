<?php

namespace App\Modules\Consultations\Models;

use App\Modules\Finance\Models\Invoice;
use Database\Factories\SessionSummaryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SessionSummary extends Model
{
    /** @use HasFactory<SessionSummaryFactory> */
    use HasFactory;

    protected $table = 'session_summaries';

    protected $fillable = ['consultation_session_id', 'duration_seconds', 'gross_paisa', 'commission_paisa', 'net_paisa', 'invoice_id', 'astrologer_notes', 'customer_summary'];

    protected function casts(): array
    {
        return ['duration_seconds' => 'integer', 'gross_paisa' => 'integer', 'commission_paisa' => 'integer', 'net_paisa' => 'integer'];
    }

    protected static function newFactory(): SessionSummaryFactory
    {
        return SessionSummaryFactory::new();
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(ConsultationSession::class, 'consultation_session_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
