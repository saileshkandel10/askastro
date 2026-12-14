<?php

namespace App\Modules\Consultations\Models;

use App\Models\User;
use Database\Factories\ConsultationParticipantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsultationParticipant extends Model
{
    /** @use HasFactory<ConsultationParticipantFactory> */
    use HasFactory;

    protected $fillable = ['consultation_session_id', 'user_id', 'role', 'joined_at', 'left_at', 'last_seen_at', 'connection_status'];

    protected function casts(): array
    {
        return ['joined_at' => 'datetime', 'left_at' => 'datetime', 'last_seen_at' => 'datetime'];
    }

    protected static function newFactory(): ConsultationParticipantFactory
    {
        return ConsultationParticipantFactory::new();
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(ConsultationSession::class, 'consultation_session_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
