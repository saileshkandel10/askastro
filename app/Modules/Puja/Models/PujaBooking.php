<?php

namespace App\Modules\Puja\Models;

use App\Models\User;
use App\Modules\Finance\Models\WalletHold;
use Illuminate\Database\Eloquent\Model;

class PujaBooking extends Model
{
    public const STATUSES = ['PENDING_PAYMENT', 'CONFIRMED', 'AWAITING_ASSIGNMENT', 'ASSIGNED', 'SCHEDULED', 'IN_PROGRESS', 'COMPLETED', 'CANCELLED', 'REFUNDED', 'DISPUTED'];

    /** Server-validated lifecycle; services enforce this map on every change. */
    public const TRANSITIONS = [
        'PENDING_PAYMENT' => ['CONFIRMED', 'CANCELLED'],
        'CONFIRMED' => ['AWAITING_ASSIGNMENT', 'ASSIGNED', 'CANCELLED', 'REFUNDED'],
        'AWAITING_ASSIGNMENT' => ['ASSIGNED', 'CANCELLED', 'REFUNDED'],
        'ASSIGNED' => ['SCHEDULED', 'AWAITING_ASSIGNMENT', 'CANCELLED', 'REFUNDED', 'DISPUTED'],
        'SCHEDULED' => ['IN_PROGRESS', 'AWAITING_ASSIGNMENT', 'ASSIGNED', 'CANCELLED', 'REFUNDED', 'DISPUTED'],
        'IN_PROGRESS' => ['COMPLETED', 'DISPUTED', 'REFUNDED'],
        'COMPLETED' => ['DISPUTED', 'REFUNDED'],
        'DISPUTED' => ['COMPLETED', 'REFUNDED', 'CANCELLED'],
        'CANCELLED' => [],
        'REFUNDED' => [],
    ];

    protected $fillable = ['uuid', 'reference', 'customer_id', 'provider_id', 'service_id', 'package_id', 'status', 'mode', 'scheduled_start_at', 'scheduled_end_at', 'timezone', 'location_address', 'location_city', 'region', 'contact_phone', 'family_details', 'sankalp_details', 'instructions', 'currency', 'base_price_paisa', 'package_price_paisa', 'addons_total_paisa', 'total_paisa','gross_total_paisa','discount_paisa','coupon_code', 'service_snapshot', 'policy_snapshot', 'commission_snapshot', 'provider_snapshot', 'wallet_hold_id', 'payment_status', 'paid_at', 'assigned_at', 'started_at', 'completed_at', 'customer_confirmed_at', 'cancelled_at', 'cancellation_reason', 'refund_paisa', 'cancellation_fee_paisa', 'refunded_at', 'dispute_reason', 'disputed_at', 'dispute_resolution', 'idempotency_key', 'metadata'];

    protected function casts(): array
    {
        return [
            'scheduled_start_at' => 'datetime', 'scheduled_end_at' => 'datetime',
            'family_details' => 'array', 'sankalp_details' => 'array',
            'base_price_paisa' => 'integer', 'package_price_paisa' => 'integer',
            'addons_total_paisa' => 'integer', 'total_paisa' => 'integer', 'gross_total_paisa' => 'integer', 'discount_paisa' => 'integer',
            'refund_paisa' => 'integer', 'cancellation_fee_paisa' => 'integer',
            'service_snapshot' => 'array', 'policy_snapshot' => 'array',
            'commission_snapshot' => 'array', 'provider_snapshot' => 'array', 'metadata' => 'array',
            'paid_at' => 'datetime', 'assigned_at' => 'datetime', 'started_at' => 'datetime',
            'completed_at' => 'datetime', 'customer_confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime', 'refunded_at' => 'datetime', 'disputed_at' => 'datetime',
        ];
    }

    public function customer()
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function provider()
    {
        return $this->belongsTo(PujaProvider::class, 'provider_id');
    }

    public function service()
    {
        return $this->belongsTo(PujaService::class, 'service_id');
    }

    public function package()
    {
        return $this->belongsTo(PujaPackage::class, 'package_id');
    }

    public function addons()
    {
        return $this->hasMany(PujaBookingAddon::class, 'booking_id');
    }

    public function events()
    {
        return $this->hasMany(PujaBookingEvent::class, 'booking_id')->orderBy('id');
    }

    public function assignments()
    {
        return $this->hasMany(PujaBookingAssignment::class, 'booking_id')->orderBy('id');
    }

    public function evidence()
    {
        return $this->hasMany(PujaCompletionEvidence::class, 'booking_id');
    }

    public function walletHold()
    {
        return $this->belongsTo(WalletHold::class, 'wallet_hold_id');
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }
}
