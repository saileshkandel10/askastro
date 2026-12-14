<?php

namespace App\Modules\Consultations\Models;

use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Astrologers\Models\PricingSnapshot;
use App\Modules\Astrologers\Models\SlotReservation;
use App\Modules\Finance\Models\WalletHold;
use Database\Factories\ConsultationRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ConsultationRequest extends Model
{
    /** @use HasFactory<ConsultationRequestFactory> */
    use HasFactory;

    public const TYPES = ['chat', 'audio', 'video'];

    public const MODES = ['instant', 'scheduled', 'free_intro'];

    protected $fillable = ['uuid', 'customer_id', 'astrologer_profile_id', 'type', 'mode', 'scheduled_at', 'estimated_minutes', 'status', 'pricing_snapshot_id', 'wallet_hold_id', 'slot_reservation_id', 'message', 'expires_at', 'accepted_at', 'rejected_at', 'cancelled_at', 'reject_reason', 'reminder_sent_at', 'metadata'];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'expires_at' => 'datetime', 'accepted_at' => 'datetime', 'rejected_at' => 'datetime', 'cancelled_at' => 'datetime', 'reminder_sent_at' => 'datetime', 'estimated_minutes' => 'integer', 'metadata' => 'array'];
    }

    protected static function newFactory(): ConsultationRequestFactory
    {
        return ConsultationRequestFactory::new();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function astrologerProfile(): BelongsTo
    {
        return $this->belongsTo(AstrologerProfile::class);
    }

    public function pricingSnapshot(): BelongsTo
    {
        return $this->belongsTo(PricingSnapshot::class);
    }

    public function walletHold(): BelongsTo
    {
        return $this->belongsTo(WalletHold::class);
    }

    public function slotReservation(): BelongsTo
    {
        return $this->belongsTo(SlotReservation::class);
    }

    public function session(): HasOne
    {
        return $this->hasOne(ConsultationSession::class);
    }
}
