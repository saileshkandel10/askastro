<?php

namespace App\Modules\Puja\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Puja\Exceptions\PujaException;
use App\Modules\Puja\Models\PujaAddon;
use App\Modules\Puja\Models\PujaBooking;
use App\Modules\Puja\Models\PujaBookingEvent;
use App\Modules\Puja\Models\PujaPackage;
use App\Modules\Puja\Models\PujaProvider;
use App\Modules\Puja\Models\PujaService;
use App\Modules\Puja\Notifications\PujaNotification;
use App\Modules\Settings\Services\SettingsService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * e-Puja booking lifecycle. Every status change goes through
 * transition() which enforces PujaBooking::TRANSITIONS and records an
 * event. Prices/policy/provider are snapshotted; the client never
 * supplies amounts. Provider double-booking is prevented inside a
 * transaction that locks the provider row before the overlap check.
 */
class PujaBookingService
{
    public function __construct(
        private readonly PujaPaymentService $payments,
        private readonly SettingsService $settings,
        private readonly AuditLogger $audit,
    ) {}

    public function create(User $customer, array $data): PujaBooking
    {
        if (! $this->settings->get('puja.enabled', true)) {
            throw new PujaException('puja_disabled', __('app.puja.errors.disabled'), 503);
        }
        // Final-audit fix: scope the client key to the customer — the
        // column is globally unique, so another customer's identical key
        // previously caused a unique-violation 500.
        if (! empty($data['idempotency_key'])) {
            $data['idempotency_key'] = 'u'.$customer->id.':'.$data['idempotency_key'];
            $existing = PujaBooking::query()->where('idempotency_key', $data['idempotency_key'])
                ->where('customer_id', $customer->id)->first();
            if ($existing) {
                return $existing;
            }
        }

        $service = PujaService::query()->with('category')->where('slug', $data['service_slug'] ?? '')
            ->orWhere('id', $data['service_id'] ?? 0)->first();
        if (! $service || ! $service->is_active || ! $service->category?->is_active) {
            throw new PujaException('puja_service_not_found', __('app.puja.errors.service_not_found'), 404);
        }

        $mode = $data['mode'] ?? 'online';
        if (! in_array($mode, $service->modes ?: ['online', 'offline'], true)) {
            throw new PujaException('puja_mode_unavailable', __('app.puja.errors.mode_unavailable'));
        }
        if ($mode === 'offline' && (empty($data['location_address']) || empty($data['location_city']))) {
            throw new PujaException('puja_location_required', __('app.puja.errors.location_required'));
        }
        $region = $data['region'] ?? $data['location_city'] ?? null;
        if (! empty($service->regions) && $region && ! in_array($region, $service->regions, true)) {
            throw new PujaException('puja_region_unavailable', __('app.puja.errors.region_unavailable'));
        }

        $package = null;
        if (! empty($data['package_id'])) {
            $package = PujaPackage::query()->where('id', $data['package_id'])
                ->where('service_id', $service->id)->where('is_active', true)->first()
                ?: throw new PujaException('puja_package_not_found', __('app.puja.errors.package_not_found'), 404);
        }

        $addons = collect();
        foreach ((array) ($data['addons'] ?? []) as $row) {
            $addonId = is_array($row) ? ($row['id'] ?? null) : $row;
            $qty = is_array($row) ? max(1, min(10, (int) ($row['quantity'] ?? 1))) : 1;
            $addon = PujaAddon::query()->where('id', $addonId)->where('service_id', $service->id)
                ->where('is_active', true)->first()
                ?: throw new PujaException('puja_addon_not_found', __('app.puja.errors.addon_not_found'), 404);
            $addons->push(['addon' => $addon, 'quantity' => $qty]);
        }

        $timezone = $data['timezone'] ?? (string) $this->settings->get('platform.timezone', 'Asia/Kathmandu');
        if (! in_array($timezone, timezone_identifiers_list(), true)) {
            throw new PujaException('puja_invalid_timezone', __('app.puja.errors.invalid_timezone'));
        }
        try {
            $start = Carbon::parse((string) $data['scheduled_at'], $timezone);
        } catch (\Throwable) {
            throw new PujaException('puja_invalid_datetime', __('app.puja.errors.invalid_datetime'));
        }
        $startAppTz = $start->copy()->setTimezone(config('app.timezone', 'Asia/Kathmandu'));
        $leadHours = (int) $this->settings->get('puja.booking_lead_hours', 12);
        $maxDays = (int) $this->settings->get('puja.max_advance_days', 90);
        if ($startAppTz->lt(now()->addHours($leadHours))) {
            throw new PujaException('puja_too_soon', __('app.puja.errors.too_soon', ['hours' => $leadHours]));
        }
        if ($startAppTz->gt(now()->addDays($maxDays))) {
            throw new PujaException('puja_too_far', __('app.puja.errors.too_far', ['days' => $maxDays]));
        }

        $duration = $package?->duration_minutes ?: $service->duration_minutes;
        $base = $package ? 0 : $service->base_price_paisa;
        $packagePrice = $package?->price_paisa ?? 0;
        $addonsTotal = $addons->sum(fn ($r) => $r['addon']->price_paisa * $r['quantity']);
        $grossTotal = $base + $packagePrice + $addonsTotal;
        $total = $grossTotal;

        $booking = DB::transaction(function () use ($customer, $data, $service, $package, $addons, $mode, $region, $timezone, $startAppTz, $duration, $base, $packagePrice, $addonsTotal, $total, $grossTotal) {
            // Phase 10 coupon (scope puja): discount reduces held total.
            $discount = 0; $coupon = null;
            if (! empty($data['coupon_code']) && $grossTotal > 0) {
                try {
                    $quote = app(\App\Modules\Marketing\Services\CouponEngine::class)
                        ->quote((string) $data['coupon_code'], 'puja', $grossTotal, $customer, $service->currency ?: 'NPR', lock: true);
                } catch (\App\Modules\Marketing\Exceptions\MarketingException $e) {
                    throw new PujaException($e->errorCode, $e->getMessage(), $e->status);
                }
                $coupon = $quote['coupon']; $discount = $quote['discount_paisa']; $total = max(0, $grossTotal - $discount);
            }
            $booking = PujaBooking::create([
                'uuid' => (string) Str::uuid(),
                'reference' => 'EP-'.now()->format('ymd').'-'.Str::upper(Str::random(6)),
                'customer_id' => $customer->id,
                'service_id' => $service->id,
                'package_id' => $package?->id,
                'status' => 'PENDING_PAYMENT',
                'mode' => $mode,
                'scheduled_start_at' => $startAppTz,
                'scheduled_end_at' => $startAppTz->copy()->addMinutes($duration),
                'timezone' => $timezone,
                'location_address' => $data['location_address'] ?? null,
                'location_city' => $data['location_city'] ?? null,
                'region' => $region,
                'contact_phone' => $data['contact_phone'] ?? null,
                'family_details' => $data['family_details'] ?? null,
                'sankalp_details' => $data['sankalp_details'] ?? null,
                'instructions' => $data['instructions'] ?? null,
                'currency' => $service->currency ?: 'NPR',
                'base_price_paisa' => $base,
                'package_price_paisa' => $packagePrice,
                'addons_total_paisa' => $addonsTotal,
                'total_paisa' => $total, 'gross_total_paisa' => $grossTotal, 'discount_paisa' => $discount,
                'coupon_code' => $coupon?->code,
                'service_snapshot' => [
                    'service_id' => $service->id, 'slug' => $service->slug,
                    'name_en' => $service->name_en, 'name_ne' => $service->name_ne, 'name_hi' => $service->name_hi,
                    'category_slug' => $service->category?->slug,
                    'duration_minutes' => $duration, 'mode' => $mode,
                    'materials_en' => $package?->materials_en ?: $service->materials_en,
                    'location_requirements' => $service->location_requirements,
                    'package' => $package ? ['id' => $package->id, 'slug' => $package->slug, 'name_en' => $package->name_en, 'price_paisa' => $package->price_paisa] : null,
                    'addons' => $addons->map(fn ($r) => ['id' => $r['addon']->id, 'name_en' => $r['addon']->name_en, 'price_paisa' => $r['addon']->price_paisa, 'quantity' => $r['quantity']])->all(),
                ],
                'policy_snapshot' => $this->policySnapshot($service),
                'idempotency_key' => $data['idempotency_key'] ?? null,
            ]);
            foreach ($addons as $row) {
                $booking->addons()->create([
                    'addon_id' => $row['addon']->id,
                    'name_snapshot' => $row['addon']->name_en,
                    'price_paisa' => $row['addon']->price_paisa,
                    'quantity' => $row['quantity'],
                ]);
            }
            if ($coupon && $discount > 0) {
                app(\App\Modules\Marketing\Services\CouponEngine::class)
                    ->redeem($coupon, $customer, 'puja', PujaBooking::class, $booking->id, $discount, $grossTotal);
            }
            $this->event($booking, null, 'PENDING_PAYMENT', $customer, 'created');

            return $booking;
        });

        return $booking->fresh(['service.category', 'package', 'addons', 'provider.user', 'events']);
    }

    /** Pay from wallet: hold funds, confirm, then assign or await assignment. */
    public function pay(User $customer, PujaBooking $booking): PujaBooking
    {
        $this->assertCustomer($customer, $booking);
        if ($booking->status !== 'PENDING_PAYMENT') {
            // Duplicate pay on an already-paid booking is a no-op success.
            if ($booking->paid_at) {
                return $booking->fresh(['service.category', 'package', 'addons', 'provider.user', 'events']);
            }
            throw new PujaException('puja_invalid_transition', __('app.puja.errors.invalid_transition'));
        }

        DB::transaction(function () use ($customer, $booking) {
            $locked = PujaBooking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'PENDING_PAYMENT') {
                return;
            }
            $this->payments->pay($locked, $customer); // throws on insufficient funds
            $this->transition($locked, 'CONFIRMED', $customer, 'payment_held');
            $booking->refresh();
        });

        $booking->refresh();
        if ($booking->status === 'CONFIRMED') {
            $assigned = $this->settings->get('puja.auto_assign', false) ? $this->autoAssign($booking) : null;
            if (! $assigned) {
                DB::transaction(fn () => $this->transition($booking->refresh(), 'AWAITING_ASSIGNMENT', null, 'awaiting_assignment'));
            }
        }

        $booking->refresh();
        if ($booking->total_paisa > 0 && \Illuminate\Support\Facades\Schema::hasTable('referrals')) {
            app(\App\Modules\Marketing\Services\ReferralService::class)
                ->qualify($customer, 'first_paid', (int) $booking->total_paisa, 'puja_booking:'.$booking->id);
        }
        $this->notify($booking->customer, 'booking_confirmed', $booking, '/e-puja/bookings/'.$booking->uuid);
        $this->notifyAdmins('booking_created', $booking);

        return $booking->fresh(['service.category', 'package', 'addons', 'provider.user', 'events']);
    }

    /** Admin/auto assignment with transactional double-booking prevention. */
    public function assign(PujaBooking $booking, PujaProvider $provider, ?User $actor, ?string $reason = null, bool $auto = false): PujaBooking
    {
        DB::transaction(function () use ($booking, $provider, $actor, $reason, $auto) {
            $lockedBooking = PujaBooking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $lockedProvider = PujaProvider::query()->whereKey($provider->id)->lockForUpdate()->firstOrFail();

            if (! in_array($lockedBooking->status, ['CONFIRMED', 'AWAITING_ASSIGNMENT', 'ASSIGNED', 'SCHEDULED'], true)) {
                throw new PujaException('puja_invalid_transition', __('app.puja.errors.invalid_transition'));
            }
            if (! $lockedProvider->isApproved()) {
                throw new PujaException('puja_provider_not_approved', __('app.puja.errors.provider_not_approved'));
            }
            if ($this->hasConflict($lockedProvider, $lockedBooking)) {
                throw new PujaException('puja_provider_conflict', __('app.puja.errors.provider_conflict'));
            }

            $lockedBooking->assignments()->whereNull('unassigned_at')
                ->update(['unassigned_at' => now()]);
            $lockedBooking->assignments()->create([
                'provider_id' => $lockedProvider->id,
                'assigned_by' => $actor?->id,
                'reason' => $reason ?: ($auto ? 'auto_assign' : 'admin_assign'),
                'assigned_at' => now(),
            ]);
            $lockedBooking->update([
                'provider_id' => $lockedProvider->id,
                'assigned_at' => now(),
                'provider_snapshot' => [
                    'provider_id' => $lockedProvider->id,
                    'display_name' => $lockedProvider->display_name,
                    'languages' => $lockedProvider->languages,
                    'service_areas' => $lockedProvider->service_areas,
                    'assigned_at' => now()->toIso8601String(),
                ],
            ]);
            if ($lockedBooking->status !== 'ASSIGNED') {
                $this->transition($lockedBooking, 'ASSIGNED', $actor, $auto ? 'auto_assigned' : 'assigned');
            } else {
                $this->event($lockedBooking, 'ASSIGNED', 'ASSIGNED', $actor, 'reassigned');
            }
            $booking->refresh();
        });

        $booking->refresh();
        if ($booking->provider?->user) {
            $this->notify($booking->provider->user, 'booking_assigned', $booking, '/e-puja/provider');
        }
        $this->notify($booking->customer, 'booking_assigned_customer', $booking, '/e-puja/bookings/'.$booking->uuid);
        if ($actor) {
            $this->audit->log('puja.booking_assigned', $booking, ['provider_id' => $provider->id, 'reason' => $reason], actor: $actor);
        }

        return $booking->fresh(['service.category', 'package', 'addons', 'provider.user', 'events']);
    }

    /** Pick the first eligible approved provider (area/mode/service/availability, no conflict). */
    public function autoAssign(PujaBooking $booking): ?PujaBooking
    {
        $candidates = PujaProvider::query()->where('status', 'approved')->where('is_available', true)
            ->orderBy('id')->get();
        foreach ($candidates as $provider) {
            if (! $this->isEligible($provider, $booking)) {
                continue;
            }
            try {
                return $this->assign($booking, $provider, null, 'auto_assign', true);
            } catch (PujaException) {
                continue; // conflict raced; try next
            }
        }

        return null;
    }

    public function isEligible(PujaProvider $provider, PujaBooking $booking): bool
    {
        if (! $provider->isApproved() || ! $provider->is_available) {
            return false;
        }
        if (! empty($provider->modes) && ! in_array($booking->mode, $provider->modes, true)) {
            return false;
        }
        if ($booking->mode === 'offline' && ! empty($provider->service_areas) && $booking->region
            && ! in_array($booking->region, $provider->service_areas, true)
            && ! in_array($booking->location_city, $provider->service_areas, true)) {
            return false;
        }
        $serviceIds = $provider->services()->pluck('puja_services.id')->all();
        if ($serviceIds !== [] && ! in_array($booking->service_id, $serviceIds, true)) {
            return false;
        }
        if (! empty($provider->unavailable_dates)
            && in_array($booking->scheduled_start_at->format('Y-m-d'), $provider->unavailable_dates, true)) {
            return false;
        }
        if (! empty($provider->weekly_availability)) {
            $day = strtolower($booking->scheduled_start_at->format('D')); // mon..sun
            $slots = $provider->weekly_availability[$day] ?? null;
            if ($slots !== null) {
                $start = $booking->scheduled_start_at->format('H:i');
                $end = $booking->scheduled_end_at->format('H:i');
                $fits = collect($slots)->contains(fn ($s) => is_array($s) && ($s[0] ?? '') <= $start && ($s[1] ?? '') >= $end);
                if (! $fits) {
                    return false;
                }
            }
        }

        return ! $this->hasConflict($provider, $booking);
    }

    public function hasConflict(PujaProvider $provider, PujaBooking $booking): bool
    {
        return PujaBooking::query()
            ->where('provider_id', $provider->id)
            ->whereKeyNot($booking->id)
            ->whereIn('status', ['ASSIGNED', 'SCHEDULED', 'IN_PROGRESS'])
            ->where('scheduled_start_at', '<', $booking->scheduled_end_at)
            ->where('scheduled_end_at', '>', $booking->scheduled_start_at)
            ->exists();
    }

    /** Provider accepts the schedule: ASSIGNED -> SCHEDULED. */
    public function accept(User $providerUser, PujaBooking $booking): PujaBooking
    {
        $this->assertProvider($providerUser, $booking);
        DB::transaction(fn () => $this->transition($booking, 'SCHEDULED', $providerUser, 'provider_accepted'));
        $this->notify($booking->customer, 'booking_scheduled', $booking->refresh(), '/e-puja/bookings/'.$booking->uuid);

        return $booking->fresh(['service.category', 'addons', 'provider.user', 'events']);
    }

    /** Provider declines before start: unassign, back to AWAITING_ASSIGNMENT. */
    public function decline(User $providerUser, PujaBooking $booking, ?string $reason = null): PujaBooking
    {
        $this->assertProvider($providerUser, $booking);
        DB::transaction(function () use ($providerUser, $booking, $reason) {
            if (! in_array($booking->status, ['ASSIGNED', 'SCHEDULED'], true)) {
                throw new PujaException('puja_invalid_transition', __('app.puja.errors.invalid_transition'));
            }
            $booking->assignments()->whereNull('unassigned_at')->update(['unassigned_at' => now()]);
            $booking->update(['provider_id' => null, 'assigned_at' => null]);
            $this->transition($booking, 'AWAITING_ASSIGNMENT', $providerUser, 'provider_declined: '.($reason ?? ''));
        });
        $this->notifyAdmins('booking_unassigned', $booking->refresh());
        if ($this->settings->get('puja.auto_assign', false)) {
            $this->autoAssign($booking->refresh());
        }

        return $booking->fresh(['service.category', 'addons', 'provider.user', 'events']);
    }

    public function start(User $actor, PujaBooking $booking, bool $isAdmin = false): PujaBooking
    {
        if (! $isAdmin) {
            $this->assertProvider($actor, $booking);
        }
        if (! $isAdmin && now()->lt($booking->scheduled_start_at->copy()->subMinutes(60))) {
            throw new PujaException('puja_too_early_to_start', __('app.puja.errors.too_early_to_start'));
        }
        DB::transaction(function () use ($actor, $booking) {
            $this->transition($booking, 'IN_PROGRESS', $actor, 'started');
            $booking->update(['started_at' => now()]);
        });
        $this->notify($booking->customer, 'booking_started', $booking->refresh(), '/e-puja/bookings/'.$booking->uuid);

        return $booking->fresh(['service.category', 'addons', 'provider.user', 'events', 'evidence']);
    }

    /** Provider completes; at least one evidence row (photo/video/link/note) required. */
    public function complete(User $providerUser, PujaBooking $booking): PujaBooking
    {
        $this->assertProvider($providerUser, $booking);
        if ($booking->evidence()->count() === 0) {
            throw new PujaException('puja_evidence_required', __('app.puja.errors.evidence_required'));
        }
        DB::transaction(function () use ($providerUser, $booking) {
            $this->transition($booking, 'COMPLETED', $providerUser, 'completed_awaiting_confirmation');
            $booking->update(['completed_at' => now()]);
        });
        $this->notify($booking->customer, 'booking_completed', $booking->refresh(), '/e-puja/bookings/'.$booking->uuid);

        return $booking->fresh(['service.category', 'addons', 'provider.user', 'events', 'evidence']);
    }

    /** Customer confirms completion: capture the hold to provider + commission. */
    public function confirm(User $customer, PujaBooking $booking): PujaBooking
    {
        $this->assertCustomer($customer, $booking);
        if ($booking->status !== 'COMPLETED' || $booking->customer_confirmed_at) {
            throw new PujaException('puja_invalid_transition', __('app.puja.errors.invalid_transition'));
        }

        return $this->captureFull($booking, $customer, 'customer_confirmed');
    }

    /** System auto-confirm after the dispute window (scheduled job). */
    public function autoConfirm(PujaBooking $booking): PujaBooking
    {
        if ($booking->status !== 'COMPLETED' || $booking->customer_confirmed_at) {
            return $booking;
        }

        return $this->captureFull($booking, null, 'auto_confirmed');
    }

    private function captureFull(PujaBooking $booking, ?User $actor, string $note): PujaBooking
    {
        DB::transaction(function () use ($booking, $actor, $note) {
            $locked = PujaBooking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if ($locked->customer_confirmed_at) {
                return;
            }
            $this->payments->settle($locked, $locked->total_paisa, $locked->provider?->user, 'puja:capture:'.$locked->uuid, 'e-Puja capture');
            $locked->update(['customer_confirmed_at' => now()]);
            $this->event($locked, $locked->status, $locked->status, $actor, $note);
            $booking->refresh();
        });
        $booking->refresh();
        if ($booking->provider?->user) {
            $this->notify($booking->provider->user, 'booking_captured', $booking, '/e-puja/provider');
        }

        return $booking->fresh(['service.category', 'addons', 'provider.user', 'events', 'evidence']);
    }

    /**
     * Cancellation with policy-snapshot tiers. Admin cancel = full refund.
     * Refund share is released from the hold; the fee share is captured
     * (split provider/commission when assigned, else platform).
     */
    public function cancel(User $actor, PujaBooking $booking, ?string $reason = null, bool $isAdmin = false): PujaBooking
    {
        if (! $isAdmin) {
            $this->assertCustomer($actor, $booking);
        }
        if (! in_array($booking->status, ['PENDING_PAYMENT', 'CONFIRMED', 'AWAITING_ASSIGNMENT', 'ASSIGNED', 'SCHEDULED'], true)) {
            throw new PujaException('puja_invalid_transition', __('app.puja.errors.invalid_transition'));
        }

        DB::transaction(function () use ($actor, $booking, $reason, $isAdmin) {
            $locked = PujaBooking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'PENDING_PAYMENT') {
                if (\Illuminate\Support\Facades\Schema::hasTable('coupon_redemptions')) {
                    app(\App\Modules\Marketing\Services\CouponEngine::class)
                        ->releaseForReference(PujaBooking::class, $locked->id);
                }
                $this->transition($locked, 'CANCELLED', $actor, 'cancelled_unpaid');
                $locked->update(['cancelled_at' => now(), 'cancellation_reason' => $reason]);
            } else {
                $refundPercent = $isAdmin ? 100 : $this->refundPercent($locked);
                $refund = intdiv($locked->total_paisa * $refundPercent, 100);
                $fee = $locked->total_paisa - $refund;
                $result = $this->payments->settle($locked, $fee, $locked->provider?->user, 'puja:cancel:'.$locked->uuid, 'e-Puja cancellation');
                $this->transition($locked, 'CANCELLED', $actor, 'cancelled_refund_'.$refundPercent.'pct');
                $locked->update([
                    'cancelled_at' => now(), 'cancellation_reason' => $reason,
                    'refund_paisa' => $result['refunded_paisa'],
                    'cancellation_fee_paisa' => $result['captured_paisa'],
                    'refunded_at' => $result['refunded_paisa'] > 0 ? now() : null,
                ]);
            }
            $booking->refresh();
        });

        $booking->refresh();
        $this->notify($booking->customer, 'booking_cancelled', $booking, '/e-puja/bookings/'.$booking->uuid);
        if ($booking->provider?->user) {
            $this->notify($booking->provider->user, 'booking_cancelled_provider', $booking, '/e-puja/provider');
        }
        if ($isAdmin) {
            $this->audit->log('puja.booking_cancelled', $booking, ['reason' => $reason, 'refund_paisa' => $booking->refund_paisa], actor: $actor);
        }

        return $booking->fresh(['service.category', 'addons', 'provider.user', 'events']);
    }

    /** Refund % from the policy snapshot + time to service. */
    public function refundPercent(PujaBooking $booking, ?Carbon $at = null): int
    {
        $policy = $booking->policy_snapshot ?? [];
        $fullHours = (int) ($policy['full_refund_hours'] ?? 72);
        $partialHours = (int) ($policy['partial_refund_hours'] ?? 24);
        $partialPercent = (int) ($policy['partial_refund_percent'] ?? 50);
        $hours = ($at ?? now())->diffInMinutes($booking->scheduled_start_at, false) / 60;
        if ($hours >= $fullHours) {
            return 100;
        }
        if ($hours >= $partialHours) {
            return max(0, min(100, $partialPercent));
        }

        return 0;
    }

    public function dispute(User $customer, PujaBooking $booking, string $reason): PujaBooking
    {
        $this->assertCustomer($customer, $booking);
        if ($booking->customer_confirmed_at) {
            throw new PujaException('puja_already_confirmed', __('app.puja.errors.already_confirmed'));
        }
        DB::transaction(function () use ($customer, $booking, $reason) {
            $this->transition($booking, 'DISPUTED', $customer, 'disputed');
            $booking->update(['dispute_reason' => $reason, 'disputed_at' => now()]);
        });
        $this->notifyAdmins('booking_disputed', $booking->refresh());
        if ($booking->provider?->user) {
            $this->notify($booking->provider->user, 'booking_disputed_provider', $booking, '/e-puja/provider');
        }

        return $booking->fresh(['service.category', 'addons', 'provider.user', 'events', 'evidence']);
    }

    /**
     * Admin dispute resolution: release_to_provider (capture full),
     * refund_full, refund_partial (capture remainder). Pre-capture only;
     * post-capture money goes through adminRefund().
     */
    public function resolveDispute(User $admin, PujaBooking $booking, string $resolution, ?int $refundPaisa = null, ?string $note = null): PujaBooking
    {
        if ($booking->status !== 'DISPUTED') {
            throw new PujaException('puja_invalid_transition', __('app.puja.errors.invalid_transition'));
        }
        DB::transaction(function () use ($admin, $booking, $resolution, $refundPaisa, $note) {
            $locked = PujaBooking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if ($resolution === 'release_to_provider') {
                $this->payments->settle($locked, $locked->total_paisa, $locked->provider?->user, 'puja:dispute-capture:'.$locked->uuid, 'e-Puja dispute release');
                $this->transition($locked, 'COMPLETED', $admin, 'dispute_released_to_provider');
                $locked->update(['customer_confirmed_at' => now(), 'dispute_resolution' => $note ?: $resolution]);
            } elseif (in_array($resolution, ['refund_full', 'refund_partial'], true)) {
                $refund = $resolution === 'refund_full' ? $locked->total_paisa : max(0, min($locked->total_paisa, (int) $refundPaisa));
                $capture = $locked->total_paisa - $refund;
                $result = $this->payments->settle($locked, $capture, $locked->provider?->user, 'puja:dispute-refund:'.$locked->uuid, 'e-Puja dispute refund');
                $this->transition($locked, 'REFUNDED', $admin, 'dispute_'.$resolution);
                $locked->update([
                    'refund_paisa' => $result['refunded_paisa'], 'refunded_at' => now(),
                    'dispute_resolution' => $note ?: $resolution,
                ]);
            } else {
                throw new PujaException('puja_invalid_resolution', __('app.puja.errors.invalid_resolution'));
            }
            $booking->refresh();
        });
        $this->audit->log('puja.dispute_resolved', $booking, ['resolution' => $resolution, 'refund_paisa' => $booking->refund_paisa], actor: $admin);
        $this->notify($booking->customer, 'dispute_resolved', $booking->refresh(), '/e-puja/bookings/'.$booking->uuid);
        if ($booking->provider?->user) {
            $this->notify($booking->provider->user, 'dispute_resolved_provider', $booking, '/e-puja/provider');
        }

        return $booking->fresh(['service.category', 'addons', 'provider.user', 'events', 'evidence']);
    }

    /** Admin refund: held bookings settle; captured bookings claw back. */
    public function adminRefund(User $admin, PujaBooking $booking, int $amountPaisa, ?string $reason = null): PujaBooking
    {
        DB::transaction(function () use ($admin, $booking, $amountPaisa) {
            $locked = PujaBooking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $meta = $locked->metadata ?? [];
            $captured = (int) ($meta['captured_paisa'] ?? 0);

            if ($locked->wallet_hold_id && $locked->walletHold?->status === 'held') {
                $refund = max(0, min($locked->total_paisa, $amountPaisa));
                $result = $this->payments->settle($locked, $locked->total_paisa - $refund, $locked->provider?->user, 'puja:admin-refund:'.$locked->uuid.':'.Str::random(6), 'e-Puja admin refund');
                $locked->update(['refund_paisa' => $locked->refund_paisa + $result['refunded_paisa'], 'refunded_at' => now()]);
                if ($refund >= $locked->total_paisa && $locked->canTransitionTo('REFUNDED')) {
                    $this->transition($locked, 'REFUNDED', $admin, 'admin_full_refund');
                } else {
                    $this->event($locked, $locked->status, $locked->status, $admin, 'admin_partial_refund');
                }
            } elseif ($captured > 0) {
                $this->payments->refundCaptured($locked, $amountPaisa, $admin, 'puja:admin-refund-captured:'.$locked->uuid.':'.Str::random(6));
                $locked->refresh();
                $meta = $locked->metadata ?? [];
                if ((int) ($meta['post_capture_refunded_paisa'] ?? 0) >= $captured && $locked->canTransitionTo('REFUNDED')) {
                    $this->transition($locked, 'REFUNDED', $admin, 'admin_full_refund_captured');
                } else {
                    $this->event($locked, $locked->status, $locked->status, $admin, 'admin_partial_refund_captured');
                }
            } else {
                throw new PujaException('puja_nothing_to_refund', __('app.puja.errors.nothing_to_refund'));
            }
            $booking->refresh();
        });
        $this->audit->log('puja.booking_refunded', $booking, ['amount_paisa' => $amountPaisa, 'reason' => $reason], actor: $admin);
        $this->notify($booking->customer, 'booking_refunded', $booking->refresh(), '/e-puja/bookings/'.$booking->uuid);

        return $booking->fresh(['service.category', 'addons', 'provider.user', 'events', 'evidence']);
    }

    public function policySnapshot(PujaService $service): array
    {
        return [
            'full_refund_hours' => (int) $this->settings->get('puja.cancel_full_refund_hours', 72),
            'partial_refund_hours' => (int) $this->settings->get('puja.cancel_partial_refund_hours', 24),
            'partial_refund_percent' => (int) $this->settings->get('puja.cancel_partial_refund_percent', 50),
            'dispute_window_hours' => (int) $this->settings->get('puja.dispute_window_hours', 72),
            'service_cancellation_policy' => $service->cancellation_policy,
            'snapshotted_at' => now()->toIso8601String(),
        ];
    }

    public function transition(PujaBooking $booking, string $to, ?User $actor, ?string $note = null): void
    {
        if ($booking->status === $to) {
            return;
        }
        if (! $booking->canTransitionTo($to)) {
            throw new PujaException('puja_invalid_transition', __('app.puja.errors.invalid_transition')." ({$booking->status} -> {$to})");
        }
        $from = $booking->status;
        $booking->update(['status' => $to]);
        $this->event($booking, $from, $to, $actor, $note);
    }

    public function event(PujaBooking $booking, ?string $from, string $to, ?User $actor, ?string $note = null): void
    {
        PujaBookingEvent::create([
            'booking_id' => $booking->id, 'actor_id' => $actor?->id,
            'from_status' => $from, 'to_status' => $to, 'note' => $note,
            'created_at' => now(),
        ]);
    }

    public function assertCustomer(User $user, PujaBooking $booking): void
    {
        if ($booking->customer_id !== $user->id) {
            throw new PujaException('puja_forbidden', __('app.puja.errors.forbidden'), 403);
        }
    }

    public function assertProvider(User $user, PujaBooking $booking): void
    {
        if (! $booking->provider || $booking->provider->user_id !== $user->id) {
            throw new PujaException('puja_forbidden', __('app.puja.errors.forbidden'), 403);
        }
        if (! $booking->provider->isApproved()) {
            throw new PujaException('puja_provider_not_approved', __('app.puja.errors.provider_not_approved'), 403);
        }
    }

    private function notify(?User $user, string $key, PujaBooking $booking, ?string $url = null): void
    {
        $user?->notify(new PujaNotification($key, [
            'reference' => $booking->reference,
            'service' => $booking->service_snapshot['name_en'] ?? '',
            'amount' => number_format($booking->total_paisa / 100, 2),
            'refund' => number_format($booking->refund_paisa / 100, 2),
            'date' => $booking->scheduled_start_at->format('Y-m-d H:i'),
        ], $url));
    }

    private function notifyAdmins(string $key, PujaBooking $booking): void
    {
        User::query()->whereHas('roles', fn ($q) => $q->whereIn('slug', ['super_admin', 'admin']))
            ->each(fn (User $admin) => $this->notify($admin, $key, $booking, '/admin/puja'));
    }
}
