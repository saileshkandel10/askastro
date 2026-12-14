<?php

namespace App\Modules\Astrologers\Services;

use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Astrologers\Models\SlotReservation;
use App\Modules\Audit\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Slot reservations ahead of Phase 4 consultations. Creation is
 * transactional with a row lock on the astrologer profile plus an
 * overlap check, so two customers cannot double-book the same slot.
 * A pricing snapshot is frozen at confirmation. No payment is taken
 * here (wallet is Phase 3) and nothing claims otherwise.
 */
class ReservationService
{
    public function __construct(
        private readonly AvailabilityEngine $availability,
        private readonly PricingEngine $pricing,
        private readonly AuditLogger $audit,
    ) {}

    public function reserve(User $customer, AstrologerProfile $profile, string $service, string $startsAtUtc, ?int $countryId = null): SlotReservation
    {
        if (! $profile->isPublic()) {
            throw ValidationException::withMessages(['astrologer' => __('app.astrologer.not_available')]);
        }
        if (! in_array($service, AstrologerProfile::SERVICES, true)) {
            throw ValidationException::withMessages(['service' => __('app.astrologer.invalid_service')]);
        }
        $schedule = $profile->schedule()->first();
        $duration = $schedule?->slot_duration_minutes ?? 30;
        $starts = CarbonImmutable::parse($startsAtUtc)->setTimezone('UTC');
        $ends = $starts->addMinutes($duration);

        return DB::transaction(function () use ($customer, $profile, $service, $starts, $ends, $countryId) {
            // Serialize reservations per astrologer.
            AstrologerProfile::query()->whereKey($profile->id)->lockForUpdate()->first();

            if (! $this->availability->isSlotAvailable($profile, $starts, $ends)
                || $this->availability->hasConflict($profile, $starts, $ends)) {
                throw ValidationException::withMessages(['starts_at' => __('app.astrologer.slot_unavailable')]);
            }

            $reservation = SlotReservation::create([
                'astrologer_profile_id' => $profile->id,
                'customer_id' => $customer->id,
                'service' => $service,
                // Stored naive in app timezone; convert so the instant
                // round-trips correctly through Eloquent datetime casts.
                'starts_at' => $starts->setTimezone(config('app.timezone')),
                'ends_at' => $ends->setTimezone(config('app.timezone')),
                'status' => 'confirmed',
            ]);
            $snapshot = $this->pricing->snapshot($profile, $service, $countryId, 'NPR', $reservation);
            $reservation->forceFill(['pricing_snapshot_id' => $snapshot->id])->save();
            $this->audit->log('astrologer.reservation_created', $reservation, null, [
                'service' => $service, 'starts_at' => $starts->toIso8601String(),
                'rate_paisa' => $snapshot->rate_paisa,
            ], $customer);

            return $reservation->refresh();
        });
    }

    public function cancel(User $actor, SlotReservation $reservation): SlotReservation
    {
        if ($reservation->customer_id !== $actor->id
            && $reservation->profile->user_id !== $actor->id
            && ! $actor->hasPermission('astrologers.view')) {
            throw ValidationException::withMessages(['reservation' => __('app.astrologer.not_your_reservation')]);
        }
        $reservation->forceFill(['status' => 'cancelled'])->save();
        $this->audit->log('astrologer.reservation_cancelled', $reservation, null, null, $actor);

        return $reservation;
    }
}
