<?php

namespace App\Modules\Astrologers\Models;

use App\Models\User;
use Database\Factories\SlotReservationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SlotReservation extends Model
{
    /** @use HasFactory<SlotReservationFactory> */
    use HasFactory;

    protected $fillable = ['astrologer_profile_id', 'customer_id', 'service', 'starts_at', 'ends_at', 'status', 'pricing_snapshot_id', 'expires_at'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    protected static function newFactory(): SlotReservationFactory
    {
        return SlotReservationFactory::new();
    }

    protected $table = 'astrologer_slot_reservations';

    public function profile(): BelongsTo
    {
        return $this->belongsTo(AstrologerProfile::class, 'astrologer_profile_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function pricingSnapshot(): BelongsTo
    {
        return $this->belongsTo(PricingSnapshot::class);
    }
}
