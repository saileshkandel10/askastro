<?php

namespace App\Modules\Consultations\Models;

use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerProfile;
use Database\Factories\ConsultationSessionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ConsultationSession extends Model
{
    /** @use HasFactory<ConsultationSessionFactory> */
    use HasFactory;

    public const REQUESTED = 'requested';

    public const ACCEPTED = 'accepted';

    public const CONNECTING = 'connecting';

    public const ACTIVE = 'active';

    public const ENDING = 'ending';

    public const COMPLETED = 'completed';

    public const REJECTED = 'rejected';

    public const CANCELLED = 'cancelled';

    public const EXPIRED = 'expired';

    public const FAILED = 'failed';

    public const DISPUTED = 'disputed';

    public const STATES = [self::REQUESTED, self::ACCEPTED, self::CONNECTING, self::ACTIVE, self::ENDING, self::COMPLETED, self::REJECTED, self::CANCELLED, self::EXPIRED, self::FAILED, self::DISPUTED];

    /** States in which the astrologer is occupied (presence = busy). */
    public const BUSY_STATES = [self::ACCEPTED, self::CONNECTING, self::ACTIVE];

    public const TERMINAL_STATES = [self::COMPLETED, self::REJECTED, self::CANCELLED, self::EXPIRED, self::FAILED];

    protected $fillable = ['uuid', 'consultation_request_id', 'customer_id', 'astrologer_profile_id', 'channel_name', 'state', 'accepted_at', 'connecting_at', 'active_started_at', 'ending_at', 'ended_at', 'ended_by', 'end_reason', 'billed_seconds', 'gross_paisa', 'commission_paisa', 'net_paisa', 'currency', 'rate_paisa_per_minute', 'last_billed_at', 'last_heartbeat_at', 'customer_last_seen_at', 'astrologer_last_seen_at', 'low_balance_warned_at', 'presence_before', 'metadata'];

    protected function casts(): array
    {
        return ['accepted_at' => 'datetime', 'connecting_at' => 'datetime', 'active_started_at' => 'datetime', 'ending_at' => 'datetime', 'ended_at' => 'datetime', 'last_billed_at' => 'datetime', 'last_heartbeat_at' => 'datetime', 'customer_last_seen_at' => 'datetime', 'astrologer_last_seen_at' => 'datetime', 'low_balance_warned_at' => 'datetime', 'billed_seconds' => 'integer', 'gross_paisa' => 'integer', 'commission_paisa' => 'integer', 'net_paisa' => 'integer', 'rate_paisa_per_minute' => 'integer', 'metadata' => 'array'];
    }

    protected static function newFactory(): ConsultationSessionFactory
    {
        return ConsultationSessionFactory::new();
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(ConsultationRequest::class, 'consultation_request_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function astrologerProfile(): BelongsTo
    {
        return $this->belongsTo(AstrologerProfile::class);
    }

    public function endedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(ConsultationParticipant::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class)->orderBy('id');
    }

    public function callSessions(): HasMany
    {
        return $this->hasMany(CallSession::class);
    }

    public function callEvents(): HasMany
    {
        return $this->hasMany(CallEvent::class);
    }

    public function billingLogs(): HasMany
    {
        return $this->hasMany(SessionBillingLog::class)->orderBy('period_index');
    }

    public function summary(): HasOne
    {
        return $this->hasOne(SessionSummary::class);
    }

    public function review(): HasOne
    {
        return $this->hasOne(ConsultationReview::class);
    }

    public function disputes(): HasMany
    {
        return $this->hasMany(ConsultationDispute::class);
    }

    public function isTerminal(): bool
    {
        return in_array($this->state, self::TERMINAL_STATES, true);
    }
}
