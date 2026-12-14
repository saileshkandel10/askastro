<?php

namespace App\Modules\Consultations\Models;

use Database\Factories\CallSessionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CallSession extends Model
{
    /** @use HasFactory<CallSessionFactory> */
    use HasFactory;

    protected $fillable = ['consultation_session_id', 'provider', 'channel_name', 'provider_ref', 'started_at', 'ended_at', 'duration_seconds', 'status', 'metadata'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'ended_at' => 'datetime', 'duration_seconds' => 'integer', 'metadata' => 'array'];
    }

    protected static function newFactory(): CallSessionFactory
    {
        return CallSessionFactory::new();
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(ConsultationSession::class, 'consultation_session_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(CallEvent::class);
    }
}
