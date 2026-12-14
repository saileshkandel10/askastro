<?php

namespace App\Modules\Consultations\Services;

use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Astrologers\Services\PricingEngine;
use App\Modules\Astrologers\Services\ReservationService;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Consultations\Events\ConsultationStateChanged;
use App\Modules\Consultations\Events\IncomingConsultationRequest;
use App\Modules\Consultations\Exceptions\AgoraNotConfiguredException;
use App\Modules\Consultations\Exceptions\ConsultationStateException;
use App\Modules\Consultations\Models\CallSession;
use App\Modules\Consultations\Models\ConsultationDispute;
use App\Modules\Consultations\Models\ConsultationParticipant;
use App\Modules\Consultations\Models\ConsultationRequest;
use App\Modules\Consultations\Models\ConsultationSession;
use App\Modules\Consultations\Notifications\ConsultationNotification;
use App\Modules\Consultations\Support\ConsultationConfig;
use App\Modules\Finance\Services\WalletService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Consultation lifecycle state machine.
 *
 * Design decision: the session row is created together with the request
 * (state REQUESTED) and session.state / request.status are kept in sync on
 * every transition, so chat/call/billing/dispute records always have a
 * session — including for rejected, cancelled and expired requests.
 *
 * Transitions:
 *   requested  -> accepted | rejected | cancelled | expired | failed
 *   accepted   -> connecting | active | cancelled | expired | failed
 *   connecting -> active | cancelled | failed
 *   active     -> ending | failed
 *   ending     -> completed | failed
 *   completed  -> disputed
 *   disputed   -> completed
 * Invalid transitions throw ConsultationStateException (map to 422).
 *
 * Presence: the astrologer is 'busy' while a session is accepted (instant /
 * free-intro, or scheduled inside its start window), connecting or active,
 * and is restored to their previous status afterwards (only if still busy).
 * A future scheduled acceptance does not make the astrologer busy and does
 * not block instant consultations.
 *
 * Broadcasts and notifications are dispatched after the service
 * transaction completes; failures are logged and never break the
 * transaction or the money movement.
 */
class ConsultationService
{
    /** @var array<string, list<string>> */
    public const TRANSITIONS = [
        ConsultationSession::REQUESTED => [
            ConsultationSession::ACCEPTED, ConsultationSession::REJECTED,
            ConsultationSession::CANCELLED, ConsultationSession::EXPIRED,
            ConsultationSession::FAILED,
        ],
        ConsultationSession::ACCEPTED => [
            ConsultationSession::CONNECTING, ConsultationSession::ACTIVE,
            ConsultationSession::CANCELLED, ConsultationSession::EXPIRED,
            ConsultationSession::FAILED,
        ],
        ConsultationSession::CONNECTING => [
            ConsultationSession::ACTIVE, ConsultationSession::CANCELLED,
            ConsultationSession::FAILED,
        ],
        ConsultationSession::ACTIVE => [
            ConsultationSession::ENDING, ConsultationSession::FAILED,
        ],
        ConsultationSession::ENDING => [
            ConsultationSession::COMPLETED, ConsultationSession::FAILED,
        ],
        ConsultationSession::COMPLETED => [ConsultationSession::DISPUTED],
        ConsultationSession::DISPUTED => [ConsultationSession::COMPLETED],
        ConsultationSession::REJECTED => [],
        ConsultationSession::CANCELLED => [],
        ConsultationSession::EXPIRED => [],
        ConsultationSession::FAILED => [],
    ];

    /** @var list<callable> */
    private array $sideEffects = [];

    public function __construct(
        private readonly ConsultationBillingService $billing,
        private readonly WalletService $wallets,
        private readonly PricingEngine $pricing,
        private readonly ReservationService $reservations,
        private readonly ConsultationConfig $config,
        private readonly AuditLogger $audit,
    ) {}

    // ------------------------------------------------------------------
    // Creation
    // ------------------------------------------------------------------

    public function createInstant(User $customer, AstrologerProfile $profile, string $type, ?string $message = null): ConsultationSession
    {
        return $this->create($customer, $profile, $type, 'instant', null, null, $message);
    }

    public function createScheduled(
        User $customer,
        AstrologerProfile $profile,
        string $type,
        CarbonInterface $scheduledAt,
        ?int $estimatedMinutes = null,
        ?string $message = null,
    ): ConsultationSession {
        return $this->create($customer, $profile, $type, 'scheduled', $scheduledAt, $estimatedMinutes, $message);
    }

    public function createFreeIntro(User $customer, AstrologerProfile $profile, string $type = 'chat', ?string $message = null): ConsultationSession
    {
        return $this->create($customer, $profile, $type, 'free_intro', null, null, $message);
    }

    private function create(
        User $customer,
        AstrologerProfile $profile,
        string $type,
        string $mode,
        ?CarbonInterface $scheduledAt,
        ?int $estimatedMinutes,
        ?string $message,
    ): ConsultationSession {
        $session = DB::transaction(function () use ($customer, $profile, $type, $mode, $scheduledAt, $estimatedMinutes, $message) {
            // Serialize per astrologer: busy check + creation are atomic.
            $profile = AstrologerProfile::query()->whereKey($profile->id)->lockForUpdate()->firstOrFail();
            $profile->loadMissing('user');

            if (! in_array($type, ConsultationRequest::TYPES, true)) {
                throw ValidationException::withMessages(['type' => __('app.consultation.invalid_type')]);
            }
            if ($profile->user_id === $customer->id) {
                throw ValidationException::withMessages(['astrologer' => __('app.consultation.cannot_consult_self')]);
            }
            if (! $profile->isPublic()) {
                throw ValidationException::withMessages(['astrologer' => __('app.consultation.astrologer_not_available')]);
            }
            if (in_array($type, ['audio', 'video'], true) && ! $this->config->agoraConfigured()) {
                throw new AgoraNotConfiguredException;
            }

            if ($mode === 'free_intro') {
                if (! $this->config->freeIntroEnabled()) {
                    throw ValidationException::withMessages(['mode' => __('app.consultation.free_intro_disabled')]);
                }
                if ($this->config->freeIntroOncePerPair() && $this->freeIntroAlreadyUsed($customer, $profile)) {
                    throw ValidationException::withMessages(['mode' => __('app.consultation.free_intro_already_used')]);
                }
            }

            if ($mode !== 'scheduled') {
                if ($profile->online_status !== 'online') {
                    throw ValidationException::withMessages(['astrologer' => __('app.consultation.astrologer_not_available')]);
                }
                if ($this->astrologerBusy($profile)) {
                    throw ValidationException::withMessages(['astrologer' => __('app.consultation.astrologer_busy')]);
                }
            }

            $now = now();
            $window = $this->config->scheduledStartWindowMinutes();
            $expiresAt = $mode === 'scheduled'
                ? CarbonImmutable::instance($scheduledAt)->addMinutes($window)
                : $now->copy()->addSeconds($this->config->requestExpirySeconds());
            $estimatedMinutes ??= $mode === 'free_intro'
                ? $this->config->freeIntroMinutes()
                : ($mode === 'scheduled'
                    ? (int) ($profile->schedule()->first()?->slot_duration_minutes ?? 30)
                    : $this->config->initialReserveMinutes());

            $request = ConsultationRequest::create([
                'uuid' => (string) Str::uuid(),
                'customer_id' => $customer->id,
                'astrologer_profile_id' => $profile->id,
                'type' => $type,
                'mode' => $mode,
                'scheduled_at' => $scheduledAt,
                'estimated_minutes' => $estimatedMinutes,
                'status' => ConsultationSession::REQUESTED,
                'message' => $message,
                'expires_at' => $expiresAt,
            ]);

            $session = ConsultationSession::create([
                'uuid' => (string) Str::uuid(),
                'consultation_request_id' => $request->id,
                'customer_id' => $customer->id,
                'astrologer_profile_id' => $profile->id,
                'channel_name' => 'consultation-'.$request->uuid,
                'state' => ConsultationSession::REQUESTED,
                'currency' => 'NPR',
                'rate_paisa_per_minute' => 0,
            ]);
            // Channel name derives from the session uuid (Agora-safe length).
            $session->forceFill(['channel_name' => 'consultation-'.$session->uuid])->save();

            foreach ([[$customer->id, 'customer'], [$profile->user_id, 'astrologer']] as [$userId, $role]) {
                ConsultationParticipant::create([
                    'consultation_session_id' => $session->id,
                    'user_id' => $userId,
                    'role' => $role,
                    'connection_status' => 'invited',
                ]);
            }

            if ($mode === 'scheduled') {
                // Phase 2 reservation: availability + double-booking check
                // under the profile lock, with its own pricing snapshot.
                // The reserved slot length is the astrologer's configured
                // slot duration; estimated_minutes is the customer's
                // estimate and does not change the slot grid.
                $reservation = $this->reservations->reserve(
                    $customer, $profile, $type,
                    CarbonImmutable::instance($scheduledAt)->setTimezone('UTC')->toIso8601String(),
                );
                $request->forceFill([
                    'slot_reservation_id' => $reservation->id,
                    'pricing_snapshot_id' => $reservation->pricing_snapshot_id,
                ])->save();
                $session->forceFill([
                    'rate_paisa_per_minute' => (int) $reservation->pricingSnapshot->rate_paisa,
                    'currency' => $reservation->pricingSnapshot->currency,
                ])->save();
            } elseif ($mode !== 'free_intro') {
                $snapshot = $this->pricing->snapshot($profile, $type, null, 'NPR', $request);
                $request->forceFill(['pricing_snapshot_id' => $snapshot->id])->save();
                $session->forceFill([
                    'rate_paisa_per_minute' => (int) $snapshot->rate_paisa,
                    'currency' => $snapshot->currency,
                ])->save();
            }
            // Free intro: rate 0, no pricing snapshot, no wallet hold.

            if ($mode !== 'free_intro') {
                // Insufficient funds abort the whole creation: no request,
                // no snapshot, no reservation is left behind.
                $wallet = $this->wallets->customerWallet($customer, $session->currency);
                $holdAmount = $this->config->initialReserveMinutes() * (int) $session->rate_paisa_per_minute;
                $hold = $this->wallets->reserve(
                    $wallet,
                    $holdAmount,
                    'consultation:'.$session->uuid.':initial-hold',
                    $type,
                    ConsultationSession::class,
                    $session->id,
                );
                if ($mode === 'scheduled') {
                    // The finance hold-expiry job must not release funds
                    // before a future scheduled session starts.
                    $hold->forceFill([
                        'expires_at' => CarbonImmutable::instance($scheduledAt)
                            ->addMinutes($window + $this->config->maxSessionMinutes())
                            ->addDay(),
                    ])->save();
                }
                $request->forceFill(['wallet_hold_id' => $hold->id])->save();
            }

            $this->audit->log('consultation.requested', $session, null, [
                'type' => $type, 'mode' => $mode,
                'rate_paisa_per_minute' => (int) $session->rate_paisa_per_minute,
                'scheduled_at' => $scheduledAt?->toIso8601String(),
            ], $customer);

            $session->load(['request', 'customer', 'astrologerProfile.user']);
            $this->queueBroadcast(new ConsultationStateChanged(clone $session));
            if ($mode !== 'scheduled') {
                $this->queueBroadcast(new IncomingConsultationRequest(clone $session, $profile->user_id));
                $this->queueNotification($profile->user, 'consultation_requested', $session);
            }

            return $session;
        });

        $this->flushSideEffects();

        return $session->refresh()->load(['request', 'participants']);
    }

    // ------------------------------------------------------------------
    // Lifecycle
    // ------------------------------------------------------------------

    public function accept(User $astrologerUser, ConsultationSession $session): ConsultationSession
    {
        return $this->act($session, function (ConsultationSession $locked) use ($astrologerUser) {
            $this->assertAstrologer($astrologerUser, $locked);
            $this->assertTransition($locked, ConsultationSession::ACCEPTED);

            $profile = AstrologerProfile::query()->whereKey($locked->astrologer_profile_id)->lockForUpdate()->firstOrFail();
            if ($this->astrologerBusy($profile, $locked->id)) {
                throw ValidationException::withMessages(['astrologer' => __('app.consultation.astrologer_busy')]);
            }
            if ($locked->request->mode === 'scheduled' && now()->gt($locked->request->expires_at)) {
                throw new ConsultationStateException($locked->state, ConsultationSession::ACCEPTED, 'Scheduled consultation start window has passed.');
            }

            $now = now();
            $this->transition($locked, ConsultationSession::ACCEPTED, ['accepted_at' => $now]);
            $locked->request->forceFill(['accepted_at' => $now])->save();
            $this->markBusyIfDue($locked, $profile);
            $this->audit->log('consultation.accepted', $locked, null, null, $astrologerUser);
            $this->queueNotification($locked->customer, 'consultation_accepted', $locked);
        });
    }

    public function reject(User $astrologerUser, ConsultationSession $session, ?string $reason = null): ConsultationSession
    {
        return $this->act($session, function (ConsultationSession $locked) use ($astrologerUser, $reason) {
            $this->assertAstrologer($astrologerUser, $locked);
            $this->assertTransition($locked, ConsultationSession::REJECTED);

            $this->transition($locked, ConsultationSession::REJECTED, ['ended_at' => now(), 'end_reason' => 'rejected']);
            $locked->request->forceFill(['rejected_at' => now(), 'reject_reason' => $reason])->save();
            $this->billing->releaseAllHolds($locked);
            $this->cancelReservation($locked);
            $this->closeParticipants($locked);
            $this->audit->log('consultation.rejected', $locked, null, ['reason' => $reason], $astrologerUser);
            $this->queueNotification($locked->customer, 'consultation_rejected', $locked, null, $reason);
        });
    }

    public function cancel(User $actor, ConsultationSession $session, ?string $reason = null): ConsultationSession
    {
        return $this->act($session, function (ConsultationSession $locked) use ($actor, $reason) {
            $this->assertParticipantOrManager($actor, $locked);
            $this->assertTransition($locked, ConsultationSession::CANCELLED);

            $this->transition($locked, ConsultationSession::CANCELLED, [
                'ended_at' => now(), 'ended_by' => $actor->id, 'end_reason' => $reason ?? 'cancelled',
            ]);
            $locked->request->forceFill(['cancelled_at' => now()])->save();
            $this->billing->releaseAllHolds($locked);
            $this->cancelReservation($locked);
            $this->closeParticipants($locked);
            $this->closeCallSession($locked, 'ended');
            $this->restorePresence($locked);
            $this->audit->log('consultation.cancelled', $locked, null, ['reason' => $reason], $actor);

            $other = $actor->id === $locked->customer_id ? $locked->astrologerProfile->user : $locked->customer;
            $this->queueNotification($other, 'consultation_cancelled', $locked, null, $reason);
        });
    }

    public function markConnecting(ConsultationSession $session, ?User $actor = null): ConsultationSession
    {
        return $this->act($session, function (ConsultationSession $locked) use ($actor) {
            if ($actor !== null) {
                $this->assertParticipantOrManager($actor, $locked);
            }
            $this->assertTransition($locked, ConsultationSession::CONNECTING);
            $this->assertWithinStartWindow($locked);

            $this->transition($locked, ConsultationSession::CONNECTING, ['connecting_at' => now()]);
            $this->markBusyIfDue($locked);
            $this->ensureCallSession($locked);
        });
    }

    /** Starts the billing clock. */
    public function activate(ConsultationSession $session, ?User $actor = null): ConsultationSession
    {
        return $this->act($session, function (ConsultationSession $locked) use ($actor) {
            if ($actor !== null) {
                $this->assertParticipantOrManager($actor, $locked);
            }
            $this->assertTransition($locked, ConsultationSession::ACTIVE);
            $this->assertWithinStartWindow($locked);

            $now = now();
            $this->transition($locked, ConsultationSession::ACTIVE, [
                'connecting_at' => $locked->connecting_at ?? $now,
                'active_started_at' => $now,
                'last_heartbeat_at' => $now,
                'customer_last_seen_at' => $now,
                'astrologer_last_seen_at' => $now,
            ]);
            $locked->participants()->update([
                'joined_at' => $now, 'last_seen_at' => $now, 'connection_status' => 'connected',
            ]);
            $this->markBusyIfDue($locked);
            $call = $this->ensureCallSession($locked);
            $call?->forceFill(['status' => 'active', 'started_at' => $call->started_at ?? $now])->save();
            $this->audit->log('consultation.activated', $locked, null, null, $actor);
        });
    }

    /**
     * End an ACTIVE session: ENDING -> final billing -> COMPLETED.
     * $actor null = system end (insufficient balance, caps, admin jobs).
     */
    public function end(?User $actor, ConsultationSession $session, string $reason = 'completed'): ConsultationSession
    {
        return $this->act($session, function (ConsultationSession $locked) use ($actor, $reason) {
            if ($actor !== null) {
                $this->assertParticipantOrManager($actor, $locked);
            }
            $this->assertTransition($locked, ConsultationSession::ENDING);

            $now = now();
            $this->transition($locked, ConsultationSession::ENDING, [
                'ending_at' => $now, 'ended_at' => $now,
                'ended_by' => $actor?->id, 'end_reason' => $reason,
            ]);
            $this->billing->finalize($locked, $now);
            $locked->refresh();
            $this->transition($locked, ConsultationSession::COMPLETED);
            $this->closeParticipants($locked);
            $this->closeCallSession($locked, 'ended');
            $this->restorePresence($locked);
            $this->audit->log('consultation.completed', $locked, null, [
                'reason' => $reason,
                'billed_seconds' => (int) $locked->billed_seconds,
                'gross_paisa' => (int) $locked->gross_paisa,
                'commission_paisa' => (int) $locked->commission_paisa,
                'net_paisa' => (int) $locked->net_paisa,
            ], $actor);
            $this->queueNotification($locked->customer, 'consultation_completed', $locked, (int) $locked->gross_paisa);
            $this->queueNotification($locked->astrologerProfile->user, 'consultation_completed', $locked, (int) $locked->net_paisa);
        });
    }

    /**
     * Fail a session (connecting/heartbeat timeout, provider error).
     * Active sessions are billed up to $endedAt (heartbeat monitor passes
     * the last heartbeat) and unused holds released.
     */
    public function fail(ConsultationSession $session, string $reason, ?CarbonInterface $endedAt = null, ?User $actor = null): ConsultationSession
    {
        return $this->act($session, function (ConsultationSession $locked) use ($reason, $endedAt, $actor) {
            $this->assertTransition($locked, ConsultationSession::FAILED);
            $endedAt ??= now();
            $wasActive = $locked->active_started_at !== null;

            if ($wasActive && $locked->state === ConsultationSession::ACTIVE) {
                // Finalize while still ACTIVE so final billing runs, then fail.
                $locked->forceFill(['ending_at' => now(), 'ended_at' => $endedAt, 'end_reason' => $reason])->save();
                $this->billing->finalize($locked, $endedAt);
                $locked->refresh();
            }
            $this->transition($locked, ConsultationSession::FAILED, [
                'ended_at' => $endedAt, 'ended_by' => $actor?->id, 'end_reason' => $reason,
            ]);
            $this->billing->releaseAllHolds($locked);
            $this->cancelReservation($locked);
            $this->closeParticipants($locked);
            $this->closeCallSession($locked, 'failed');
            $this->restorePresence($locked);
            $this->audit->log('consultation.failed', $locked, null, ['reason' => $reason], $actor);
            $this->queueNotification($locked->customer, 'consultation_cancelled', $locked, null, $reason);
        });
    }

    public function heartbeat(User $user, ConsultationSession $session): ConsultationSession
    {
        return $this->act($session, function (ConsultationSession $locked) use ($user) {
            $participant = $locked->participants()->where('user_id', $user->id)->first();
            if ($participant === null) {
                throw ValidationException::withMessages(['session' => __('app.consultation.not_participant')]);
            }
            if ($locked->isTerminal()) {
                throw new ConsultationStateException($locked->state, null, 'Session has ended.');
            }
            $now = now();
            $participant->forceFill([
                'last_seen_at' => $now,
                'connection_status' => 'connected',
                'joined_at' => $participant->joined_at ?? $now,
            ])->save();
            $locked->forceFill([
                'last_heartbeat_at' => $now,
                $participant->role === 'customer' ? 'customer_last_seen_at' : 'astrologer_last_seen_at' => $now,
            ])->save();
        }, broadcast: false);
    }

    // ------------------------------------------------------------------
    // Disputes
    // ------------------------------------------------------------------

    public function dispute(User $customer, ConsultationSession $session, string $reason, ?string $details = null): ConsultationDispute
    {
        $dispute = null;
        $this->act($session, function (ConsultationSession $locked) use ($customer, $reason, $details, &$dispute) {
            if ($locked->customer_id !== $customer->id) {
                throw ValidationException::withMessages(['session' => __('app.consultation.not_participant')]);
            }
            $this->assertTransition($locked, ConsultationSession::DISPUTED);
            if ($locked->disputes()->whereIn('status', ['open', 'under_review'])->exists()) {
                throw ValidationException::withMessages(['dispute' => __('app.consultation.dispute_already_open')]);
            }

            $dispute = ConsultationDispute::create([
                'consultation_session_id' => $locked->id,
                'raised_by' => $customer->id,
                'reason' => $reason,
                'details' => $details,
                'status' => 'open',
            ]);
            $this->transition($locked, ConsultationSession::DISPUTED);
            $this->audit->log('consultation.dispute_opened', $locked, null, [
                'dispute_id' => $dispute->id, 'reason' => $reason,
            ], $customer);
            $this->queueNotification($locked->astrologerProfile->user, 'consultation_dispute_opened', $locked);
            $this->queueNotification($locked->customer, 'consultation_dispute_opened', $locked);
        });

        return $dispute->refresh();
    }

    public function resolveDispute(User $admin, ConsultationDispute $dispute, string $resolution, int $refundPaisa = 0): ConsultationDispute
    {
        if (! $admin->hasAnyPermission(['consultations.disputes.resolve', 'consultations.manage'])) {
            throw new AuthorizationException('You cannot resolve consultation disputes.');
        }

        $resolved = null;
        $this->act($dispute->session, function (ConsultationSession $locked) use ($admin, $dispute, $resolution, $refundPaisa, &$resolved) {
            $lockedDispute = ConsultationDispute::query()->whereKey($dispute->id)->lockForUpdate()->firstOrFail();
            if (! in_array($lockedDispute->status, ['open', 'under_review'], true)) {
                throw new ConsultationStateException($lockedDispute->status, 'resolved', 'Dispute is not open.');
            }
            if ($refundPaisa < 0) {
                throw ValidationException::withMessages(['refund_paisa' => __('app.consultation.invalid_type')]);
            }

            $journalId = null;
            $refundMeta = null;
            if ($refundPaisa > 0) {
                $result = $this->billing->refundForDispute($locked, $lockedDispute, $refundPaisa, $admin);
                $journalId = $result['journal']->id;
                $refundMeta = [
                    'astrologer_debited_paisa' => $result['astrologer_debited_paisa'],
                    'commission_reversed_paisa' => $result['commission_reversed_paisa'],
                    'receivable_paisa' => $result['receivable_paisa'],
                ];
            }

            $lockedDispute->forceFill([
                'status' => 'resolved',
                'resolution' => $resolution,
                'refund_paisa' => $refundPaisa,
                'journal_entry_id' => $journalId,
                'resolved_by' => $admin->id,
                'resolved_at' => now(),
                'metadata' => $refundMeta,
            ])->save();
            $resolved = $lockedDispute;

            if ($locked->state === ConsultationSession::DISPUTED) {
                $this->transition($locked, ConsultationSession::COMPLETED);
            }
            $this->audit->log('consultation.dispute_resolved', $locked, null, [
                'dispute_id' => $lockedDispute->id, 'refund_paisa' => $refundPaisa,
            ] + ($refundMeta ?? []), $admin);
            $this->queueNotification($locked->customer, 'consultation_dispute_resolved', $locked, $refundPaisa);
            $this->queueNotification($locked->astrologerProfile->user, 'consultation_dispute_resolved', $locked, $refundPaisa);
        });

        return $resolved->refresh();
    }

    // ------------------------------------------------------------------
    // Scheduled maintenance (jobs call these; all idempotent)
    // ------------------------------------------------------------------

    /** Expire unanswered instant/free requests and missed scheduled sessions. */
    public function expireStale(?CarbonInterface $now = null): int
    {
        $now ??= now();
        $count = 0;

        ConsultationSession::query()
            ->where(function ($q) {
                // expires_at is the acceptance deadline for instant/free
                // requests (accepted ones are governed by the connecting
                // timeout instead) and the missed-start deadline for
                // scheduled sessions in either state.
                $q->where('state', ConsultationSession::REQUESTED)
                    ->orWhere(fn ($q) => $q->where('state', ConsultationSession::ACCEPTED)
                        ->whereHas('request', fn ($r) => $r->where('mode', 'scheduled')));
            })
            ->whereHas('request', fn ($q) => $q->whereNotNull('expires_at')->where('expires_at', '<', $now))
            ->orderBy('id')->chunkById(100, function ($sessions) use (&$count) {
                foreach ($sessions as $session) {
                    try {
                        $this->expire($session);
                        $count++;
                    } catch (ConsultationStateException) {
                        // Raced with accept/cancel; not stale anymore.
                    }
                }
            });

        return $count;
    }

    public function expire(ConsultationSession $session): ConsultationSession
    {
        return $this->act($session, function (ConsultationSession $locked) {
            $this->assertTransition($locked, ConsultationSession::EXPIRED);
            $this->transition($locked, ConsultationSession::EXPIRED, [
                'ended_at' => now(), 'end_reason' => 'expired',
            ]);
            $this->billing->releaseAllHolds($locked);
            $this->cancelReservation($locked);
            $this->closeParticipants($locked);
            $this->restorePresence($locked);
            $this->audit->log('consultation.expired', $locked);
            $this->queueNotification($locked->customer, 'consultation_cancelled', $locked);
        });
    }

    /** Fail sessions stuck in accepted (instant/free) or connecting. */
    public function timeoutConnecting(?CarbonInterface $now = null): int
    {
        $now ??= now();
        $deadline = CarbonImmutable::instance($now)->subSeconds($this->config->connectingTimeoutSeconds());
        $count = 0;

        $sessions = ConsultationSession::query()
            ->where(function ($q) use ($deadline) {
                $q->where(fn ($q) => $q->where('state', ConsultationSession::CONNECTING)
                    ->where('connecting_at', '<', $deadline))
                    ->orWhere(fn ($q) => $q->where('state', ConsultationSession::ACCEPTED)
                        ->where('accepted_at', '<', $deadline)
                        ->whereHas('request', fn ($r) => $r->where('mode', '!=', 'scheduled')));
            })
            ->orderBy('id')->get();

        foreach ($sessions as $session) {
            try {
                $this->fail($session, 'connecting_timeout');
                $count++;
            } catch (ConsultationStateException) {
            }
        }

        return $count;
    }

    /**
     * Fail ACTIVE sessions where BOTH participants have been silent past
     * the heartbeat timeout; billing finalizes to the last heartbeat.
     */
    public function monitorHeartbeats(?CarbonInterface $now = null): int
    {
        $now ??= now();
        $deadline = CarbonImmutable::instance($now)->subSeconds($this->config->heartbeatTimeoutSeconds());
        $count = 0;

        ConsultationSession::query()
            ->where('state', ConsultationSession::ACTIVE)
            ->orderBy('id')->chunkById(100, function ($sessions) use ($deadline, &$count) {
                foreach ($sessions as $session) {
                    $customerSeen = $session->customer_last_seen_at ?? $session->active_started_at;
                    $astrologerSeen = $session->astrologer_last_seen_at ?? $session->active_started_at;
                    if ($customerSeen === null || $astrologerSeen === null) {
                        continue;
                    }
                    if ($customerSeen->lt($deadline) && $astrologerSeen->lt($deadline)) {
                        $lastHeartbeat = $customerSeen->max($astrologerSeen);
                        try {
                            $this->fail($session, 'heartbeat_timeout', $lastHeartbeat);
                            $count++;
                        } catch (ConsultationStateException) {
                        }
                    }
                }
            });

        return $count;
    }

    /**
     * Remind both parties about scheduled sessions starting within the
     * next hour (once), and ring the astrologer when a still-unaccepted
     * scheduled session enters its start window (once).
     */
    public function remindScheduled(?CarbonInterface $now = null): int
    {
        $now ??= now();
        $count = 0;
        $window = $this->config->scheduledStartWindowMinutes();

        $sessions = ConsultationSession::query()
            ->with(['request', 'customer', 'astrologerProfile.user'])
            ->whereIn('state', [ConsultationSession::REQUESTED, ConsultationSession::ACCEPTED])
            ->whereHas('request', fn ($q) => $q->where('mode', 'scheduled')
                ->whereBetween('scheduled_at', [
                    CarbonImmutable::instance($now)->subMinutes($window),
                    CarbonImmutable::instance($now)->addHour(),
                ]))
            ->orderBy('id')->get();

        foreach ($sessions as $session) {
            $request = $session->request;
            if ($request->reminder_sent_at === null) {
                $request->forceFill(['reminder_sent_at' => $now])->save();
                $this->queueNotification($session->customer, 'consultation_reminder', $session);
                $this->queueNotification($session->astrologerProfile->user, 'consultation_reminder', $session);
                $count++;
            }
            $meta = $request->metadata ?? [];
            if ($session->state === ConsultationSession::REQUESTED
                && empty($meta['incoming_broadcast_at'])
                && $now->gte($request->scheduled_at->copy()->subMinutes($window))) {
                $meta['incoming_broadcast_at'] = $now->toIso8601String();
                $request->forceFill(['metadata' => $meta])->save();
                $this->queueBroadcast(new IncomingConsultationRequest(clone $session, $session->astrologerProfile->user_id));
                $this->queueNotification($session->astrologerProfile->user, 'consultation_requested', $session);
            }
        }

        $this->flushSideEffects();

        return $count;
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    /**
     * Run $work against a locked, freshly-loaded session inside a
     * transaction, then dispatch queued broadcasts/notifications.
     */
    private function act(ConsultationSession $session, callable $work, bool $broadcast = true): ConsultationSession
    {
        $result = DB::transaction(function () use ($session, $work) {
            $locked = ConsultationSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            $locked->load(['request', 'customer', 'astrologerProfile.user', 'participants']);
            $work($locked);

            return $locked;
        });

        $this->flushSideEffects();
        $session->forceFill($result->getAttributes());
        $session->setRelations($result->getRelations());

        return $result->refresh()->load(['request', 'participants']);
    }

    private function transition(ConsultationSession $session, string $to, array $attributes = []): void
    {
        $this->assertTransition($session, $to);
        $from = $session->state;
        $session->forceFill(array_merge($attributes, ['state' => $to]))->save();
        $session->request->forceFill(['status' => $to])->save();
        $this->queueBroadcast(new ConsultationStateChanged(clone $session, $from));
    }

    private function assertTransition(ConsultationSession $session, string $to): void
    {
        if (! in_array($to, self::TRANSITIONS[$session->state] ?? [], true)) {
            throw new ConsultationStateException($session->state, $to);
        }
    }

    private function assertAstrologer(User $user, ConsultationSession $session): void
    {
        if ($session->astrologerProfile->user_id !== $user->id) {
            throw ValidationException::withMessages(['session' => __('app.consultation.not_your_request')]);
        }
    }

    private function assertParticipantOrManager(User $actor, ConsultationSession $session): void
    {
        $isParticipant = $actor->id === $session->customer_id
            || $actor->id === $session->astrologerProfile->user_id;
        if (! $isParticipant && ! $actor->hasPermission('consultations.manage')) {
            throw ValidationException::withMessages(['session' => __('app.consultation.not_participant')]);
        }
    }

    private function assertWithinStartWindow(ConsultationSession $session): void
    {
        $request = $session->request;
        if ($request->mode !== 'scheduled') {
            return;
        }
        $window = $this->config->scheduledStartWindowMinutes();
        $now = now();
        if ($now->lt($request->scheduled_at->copy()->subMinutes($window))
            || $now->gt($request->scheduled_at->copy()->addMinutes($window))) {
            throw new ConsultationStateException(
                $session->state, ConsultationSession::ACTIVE,
                __('app.consultation.outside_start_window'),
            );
        }
    }

    /**
     * Is the astrologer occupied right now? Connecting/active always;
     * accepted only for instant/free-intro or a scheduled session inside
     * its start window (a future booking must not block instant work).
     */
    private function astrologerBusy(AstrologerProfile $profile, ?int $exceptSessionId = null): bool
    {
        $window = $this->config->scheduledStartWindowMinutes();
        $now = now();

        return ConsultationSession::query()
            ->where('astrologer_profile_id', $profile->id)
            ->when($exceptSessionId, fn ($q) => $q->whereKeyNot($exceptSessionId))
            ->where(function ($q) use ($now, $window) {
                $q->whereIn('state', [ConsultationSession::CONNECTING, ConsultationSession::ACTIVE])
                    ->orWhere(fn ($q) => $q->where('state', ConsultationSession::ACCEPTED)
                        ->whereHas('request', fn ($r) => $r->where('mode', '!=', 'scheduled')
                            ->orWhereBetween('scheduled_at', [
                                $now->copy()->subMinutes($window),
                                $now->copy()->addMinutes($window),
                            ])));
            })
            ->exists();
    }

    private function freeIntroAlreadyUsed(User $customer, AstrologerProfile $profile): bool
    {
        return ConsultationRequest::query()
            ->where('customer_id', $customer->id)
            ->where('astrologer_profile_id', $profile->id)
            ->where('mode', 'free_intro')
            ->whereIn('status', [
                ConsultationSession::ACCEPTED, ConsultationSession::CONNECTING,
                ConsultationSession::ACTIVE, ConsultationSession::ENDING,
                ConsultationSession::COMPLETED, ConsultationSession::DISPUTED,
            ])
            ->exists();
    }

    /** Set presence busy when the session is actually due to run. */
    private function markBusyIfDue(ConsultationSession $session, ?AstrologerProfile $profile = null): void
    {
        $request = $session->request;
        if ($request->mode === 'scheduled') {
            $window = $this->config->scheduledStartWindowMinutes();
            $now = now();
            if ($now->lt($request->scheduled_at->copy()->subMinutes($window))
                || $now->gt($request->scheduled_at->copy()->addMinutes($window))) {
                return; // future booking: astrologer stays available
            }
        }

        $profile ??= AstrologerProfile::query()->whereKey($session->astrologer_profile_id)->lockForUpdate()->firstOrFail();
        if ($session->presence_before === null) {
            $session->forceFill(['presence_before' => $profile->online_status])->save();
        }
        if ($profile->online_status !== 'busy') {
            $profile->forceFill(['online_status' => 'busy', 'last_seen_at' => now()])->save();
        }
        $session->setRelation('astrologerProfile', $profile);
    }

    private function restorePresence(ConsultationSession $session): void
    {
        if ($session->presence_before === null) {
            return;
        }
        $profile = AstrologerProfile::query()->whereKey($session->astrologer_profile_id)->lockForUpdate()->first();
        if ($profile === null || $profile->online_status !== 'busy') {
            return; // astrologer changed status themselves; respect it
        }
        if ($this->astrologerBusy($profile, $session->id)) {
            return; // another live session still occupies them
        }
        $profile->forceFill([
            'online_status' => $session->presence_before === 'busy' ? 'online' : $session->presence_before,
            'last_seen_at' => now(),
        ])->save();
    }

    private function cancelReservation(ConsultationSession $session): void
    {
        $reservation = $session->request->slotReservation;
        if ($reservation !== null && in_array($reservation->status, ['held', 'confirmed'], true)) {
            $reservation->forceFill(['status' => 'cancelled'])->save();
        }
    }

    private function closeParticipants(ConsultationSession $session): void
    {
        $session->participants()->whereNull('left_at')->update([
            'left_at' => now(), 'connection_status' => 'left',
        ]);
    }

    private function ensureCallSession(ConsultationSession $session): ?CallSession
    {
        if (! in_array($session->request->type, ['audio', 'video'], true)) {
            return null;
        }

        return CallSession::query()->firstOrCreate(
            ['consultation_session_id' => $session->id, 'provider' => 'agora', 'status' => 'pending'],
            ['channel_name' => $session->channel_name],
        );
    }

    private function closeCallSession(ConsultationSession $session, string $status): void
    {
        $session->callSessions()->whereIn('status', ['pending', 'active'])->get()
            ->each(function (CallSession $call) use ($session, $status) {
                $endedAt = $session->ended_at ?? now();
                $call->forceFill([
                    'status' => $status,
                    'ended_at' => $endedAt,
                    'duration_seconds' => $call->started_at
                        ? max(0, (int) $call->started_at->diffInSeconds($endedAt, false))
                        : 0,
                ])->save();
            });
    }

    private function queueBroadcast(object $event): void
    {
        $this->sideEffects[] = fn () => event($event);
    }

    private function queueNotification(?User $user, string $key, ConsultationSession $session, ?int $amountPaisa = null, ?string $reason = null): void
    {
        if ($user === null) {
            return;
        }
        $snapshot = clone $session;
        $this->sideEffects[] = fn () => $user->notify(new ConsultationNotification($key, $snapshot, $amountPaisa, $reason));
    }

    private function flushSideEffects(): void
    {
        $effects = $this->sideEffects;
        $this->sideEffects = [];
        foreach ($effects as $effect) {
            try {
                $effect();
            } catch (\Throwable $e) {
                // Broadcast/notification failures never break transactions.
                Log::warning('Consultation side effect failed', ['error' => $e->getMessage()]);
            }
        }
    }
}
