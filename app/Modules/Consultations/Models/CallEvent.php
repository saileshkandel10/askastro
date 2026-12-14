<?php

namespace App\Modules\Consultations\Models;

use Database\Factories\CallEventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CallEvent extends Model
{
    /** @use HasFactory<CallEventFactory> */
    use HasFactory;

    protected $fillable = ['call_session_id', 'consultation_session_id', 'source', 'event_type', 'payload', 'idempotency_key'];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }

    protected static function newFactory(): CallEventFactory
    {
        return CallEventFactory::new();
    }

    public function callSession(): BelongsTo
    {
        return $this->belongsTo(CallSession::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(ConsultationSession::class, 'consultation_session_id');
    }
}
