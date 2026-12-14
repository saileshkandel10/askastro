<?php

namespace App\Modules\Consultations\Services;

use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Consultations\Models\ChatMessage;
use App\Modules\Consultations\Models\ConsultationDispute;
use App\Modules\Consultations\Models\ConsultationRequest;
use App\Modules\Consultations\Models\ConsultationSession;
use App\Modules\Consultations\Support\ConsultationConfig;

/**
 * Single presenter shape for a consultation session, shared by the web
 * (Inertia props), API v1, admin and broadcast payloads so the frontend
 * and Flutter clients see identical contracts.
 *
 * Money is integer paisa. Timestamps are ISO-8601 UTC. `server_now` lets
 * clients render elapsed/remaining time without trusting the device clock.
 */
class ConsultationPresenter
{
    public function __construct(
        private readonly ConsultationBillingService $billing,
        private readonly ConsultationConfig $config,
    ) {}

    /**
     * Full workspace/detail shape.
     *
     * @return array<string, mixed>
     */
    public function detail(ConsultationSession $session, ?User $viewer = null, bool $withFunds = true): array
    {
        $session->loadMissing([
            'request', 'customer', 'astrologerProfile.user',
            'participants', 'summary.invoice', 'review', 'disputes',
        ]);
        $request = $session->request;
        $profile = $session->astrologerProfile;
        $viewerRole = $this->viewerRole($session, $viewer);
        $isParticipant = in_array($viewerRole, ['customer', 'astrologer'], true);

        $remaining = null;
        $held = null;
        if ($withFunds && ($isParticipant || ($viewer?->hasAnyPermission(['consultations.view', 'consultations.billing.view', 'consultations.manage']) ?? false))) {
            $remaining = $this->billing->remainingFundsPaisa($session);
            $held = $this->billing->heldRemainderPaisa($session);
        }

        $latestDispute = $session->disputes->sortByDesc('id')->first();

        return [
            'uuid' => $session->uuid,
            'request_uuid' => $request?->uuid,
            'type' => $request?->type,
            'mode' => $request?->mode,
            'state' => $session->state,
            // Echo/Reverb private channel name (without the private- prefix)
            // and the Agora channel name; they are deliberately different.
            'broadcast_channel' => 'consultation.'.$session->uuid,
            'agora_channel' => $session->channel_name,
            'astrologer' => $profile ? [
                'profile_id' => $profile->id,
                'slug' => $profile->slug,
                'name' => $profile->display_name,
                'avatar_url' => $profile->user?->avatarUrl(),
                'online_status' => $profile->online_status,
                'rating_average' => (float) $profile->rating_average,
                'rating_count' => (int) $profile->rating_count,
            ] : null,
            'customer' => [
                'id' => $session->customer_id,
                'name' => $session->customer?->name,
                'avatar_url' => $session->customer?->avatarUrl(),
            ],
            'viewer_role' => $viewerRole,
            'is_participant' => $isParticipant,
            'rate_paisa_per_minute' => (int) $session->rate_paisa_per_minute,
            'currency' => $session->currency,
            'scheduled_at' => $request?->scheduled_at?->toIso8601String(),
            'estimated_minutes' => $request?->estimated_minutes,
            'request_message' => $request?->message,
            'expires_at' => $request?->expires_at?->toIso8601String(),
            'accepted_at' => $session->accepted_at?->toIso8601String(),
            'connecting_at' => $session->connecting_at?->toIso8601String(),
            'active_started_at' => $session->active_started_at?->toIso8601String(),
            'ended_at' => $session->ended_at?->toIso8601String(),
            'end_reason' => $session->end_reason,
            'server_now' => now()->toIso8601String(),
            'billed_seconds' => (int) $session->billed_seconds,
            'gross_paisa' => (int) $session->gross_paisa,
            'commission_paisa' => (int) $session->commission_paisa,
            'net_paisa' => (int) $session->net_paisa,
            // Astrologer-side estimate of earnings captured so far.
            'earnings_estimate_paisa' => (int) $session->net_paisa,
            'remaining_funds_paisa' => $remaining,
            'held_paisa' => $held,
            'low_balance' => $this->isLowBalance($session, $remaining),
            'participants' => $session->participants->map(fn ($p) => [
                'user_id' => $p->user_id,
                'role' => $p->role,
                'connection_status' => $p->connection_status,
                'joined_at' => $p->joined_at?->toIso8601String(),
                'left_at' => $p->left_at?->toIso8601String(),
                'last_seen_at' => $p->last_seen_at?->toIso8601String(),
            ])->values()->all(),
            'summary' => $session->summary ? [
                'duration_seconds' => (int) $session->summary->duration_seconds,
                'gross_paisa' => (int) $session->summary->gross_paisa,
                'commission_paisa' => (int) $session->summary->commission_paisa,
                'net_paisa' => (int) $session->summary->net_paisa,
                'invoice_number' => $session->summary->invoice?->number,
                'customer_summary' => $session->summary->customer_summary,
                // Astrologer notes are only for the astrologer/admin.
                'astrologer_notes' => in_array($viewerRole, ['astrologer', 'admin'], true)
                    ? $session->summary->astrologer_notes : null,
            ] : null,
            'review' => $session->review ? [
                'id' => $session->review->id,
                'rating' => (int) $session->review->rating,
                'body' => $session->review->body,
                'status' => $session->review->status,
                'created_at' => $session->review->created_at?->toIso8601String(),
            ] : null,
            'dispute' => $latestDispute ? [
                'id' => $latestDispute->id,
                'reason' => $latestDispute->reason,
                'details' => $latestDispute->details,
                'status' => $latestDispute->status,
                'resolution' => $latestDispute->resolution,
                'refund_paisa' => (int) $latestDispute->refund_paisa,
                'created_at' => $latestDispute->created_at?->toIso8601String(),
                'resolved_at' => $latestDispute->resolved_at?->toIso8601String(),
            ] : null,
            'agora_configured' => $this->config->agoraConfigured(),
            'free_intro' => $profile ? $this->freeIntro($viewer, $profile) : null,
            // UI affordances only — the server re-checks every action.
            'can' => $this->capabilities($session, $viewerRole),
            'created_at' => $session->created_at?->toIso8601String(),
        ];
    }

    /**
     * List-row shape (no per-row wallet queries).
     *
     * @return array<string, mixed>
     */
    public function listItem(ConsultationSession $session, ?User $viewer = null): array
    {
        return $this->detail($session, $viewer, withFunds: false);
    }

    /**
     * Poll-fallback state payload (GET .../state).
     *
     * @return array<string, mixed>
     */
    public function state(ConsultationSession $session, ?User $viewer = null): array
    {
        $session->loadMissing(['request', 'participants']);
        $remaining = $this->billing->remainingFundsPaisa($session);

        return [
            'uuid' => $session->uuid,
            'state' => $session->state,
            'type' => $session->request?->type,
            'mode' => $session->request?->mode,
            'server_now' => now()->toIso8601String(),
            'active_started_at' => $session->active_started_at?->toIso8601String(),
            'ended_at' => $session->ended_at?->toIso8601String(),
            'end_reason' => $session->end_reason,
            'billed_seconds' => (int) $session->billed_seconds,
            'gross_paisa' => (int) $session->gross_paisa,
            'commission_paisa' => (int) $session->commission_paisa,
            'net_paisa' => (int) $session->net_paisa,
            'rate_paisa_per_minute' => (int) $session->rate_paisa_per_minute,
            'currency' => $session->currency,
            'remaining_funds_paisa' => $remaining,
            'low_balance' => $this->isLowBalance($session, $remaining),
            'participants' => $session->participants->map(fn ($p) => [
                'user_id' => $p->user_id,
                'role' => $p->role,
                'connection_status' => $p->connection_status,
                'last_seen_at' => $p->last_seen_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /**
     * Chat message shape (history, send response, MessageSent broadcast).
     *
     * @return array<string, mixed>
     */
    public function message(ChatMessage $message, string $downloadRoute = 'consultations.attachments.download'): array
    {
        $message->loadMissing(['attachments', 'session']);
        $session = $message->session;

        return [
            'id' => $message->id,
            'uuid' => $message->uuid,
            'session_uuid' => $session?->uuid,
            'sender_id' => $message->sender_id,
            'sender_role' => $session === null || $message->sender_id === null
                ? 'system'
                : ($message->sender_id === $session->customer_id ? 'customer' : 'astrologer'),
            'type' => $message->type,
            'body' => $message->body,
            'client_uuid' => $message->client_uuid,
            'delivered_at' => $message->delivered_at?->toIso8601String(),
            'read_at' => $message->read_at?->toIso8601String(),
            'created_at' => $message->created_at?->toIso8601String(),
            'attachments' => $message->attachments->map(fn ($a) => [
                'id' => $a->id,
                'original_name' => $a->original_name,
                'mime' => $a->mime,
                'size' => (int) $a->size,
                'download_url' => $session
                    ? route($downloadRoute, ['uuid' => $session->uuid, 'attachment' => $a->id])
                    : null,
            ])->values()->all(),
        ];
    }

    /**
     * Admin dispute row shape.
     *
     * @return array<string, mixed>
     */
    public function disputeItem(ConsultationDispute $dispute): array
    {
        $dispute->loadMissing(['session.request', 'session.customer', 'session.astrologerProfile', 'raisedBy']);
        $session = $dispute->session;

        return [
            'id' => $dispute->id,
            'session_uuid' => $session?->uuid,
            'type' => $session?->request?->type,
            'mode' => $session?->request?->mode,
            'session_state' => $session?->state,
            'customer' => ['id' => $session?->customer_id, 'name' => $session?->customer?->name],
            'astrologer' => [
                'slug' => $session?->astrologerProfile?->slug,
                'name' => $session?->astrologerProfile?->display_name,
            ],
            'raised_by' => $dispute->raisedBy?->name,
            'reason' => $dispute->reason,
            'details' => $dispute->details,
            'status' => $dispute->status,
            'resolution' => $dispute->resolution,
            'refund_paisa' => (int) $dispute->refund_paisa,
            'gross_paisa' => (int) ($session?->gross_paisa ?? 0),
            'currency' => $session?->currency,
            'created_at' => $dispute->created_at?->toIso8601String(),
            'resolved_at' => $dispute->resolved_at?->toIso8601String(),
        ];
    }

    /**
     * Free-intro availability for a viewer against a profile.
     *
     * @return array{enabled: bool, minutes: int, eligible: bool}
     */
    public function freeIntro(?User $viewer, AstrologerProfile $profile): array
    {
        $enabled = $this->config->freeIntroEnabled();
        $eligible = $enabled
            && $viewer !== null
            && $viewer->id !== $profile->user_id
            && ! ($this->config->freeIntroOncePerPair() && $this->freeIntroUsed($viewer, $profile));

        return [
            'enabled' => $enabled,
            'minutes' => $this->config->freeIntroMinutes(),
            'eligible' => $eligible,
        ];
    }

    private function freeIntroUsed(User $customer, AstrologerProfile $profile): bool
    {
        return ConsultationRequest::query()
            ->where('customer_id', $customer->id)
            ->where('astrologer_profile_id', $profile->id)
            ->where('mode', 'free_intro')
            // Mirrors ConsultationService::freeIntroAlreadyUsed() exactly.
            ->whereIn('status', [
                ConsultationSession::ACCEPTED, ConsultationSession::CONNECTING,
                ConsultationSession::ACTIVE, ConsultationSession::ENDING,
                ConsultationSession::COMPLETED, ConsultationSession::DISPUTED,
            ])
            ->exists();
    }

    private function viewerRole(ConsultationSession $session, ?User $viewer): ?string
    {
        if ($viewer === null) {
            return null;
        }
        if ($viewer->id === $session->customer_id) {
            return 'customer';
        }
        if ($viewer->id === $session->astrologerProfile?->user_id) {
            return 'astrologer';
        }

        return $viewer->hasAnyPermission(['consultations.view', 'consultations.manage', 'consultations.messages.view'])
            ? 'admin' : null;
    }

    private function isLowBalance(ConsultationSession $session, ?int $remaining): bool
    {
        if ($remaining === null || $session->rate_paisa_per_minute <= 0) {
            return false;
        }
        if (! in_array($session->state, [ConsultationSession::CONNECTING, ConsultationSession::ACTIVE], true)) {
            return false;
        }
        $threshold = $this->config->lowBalanceWarningMinutes() * (int) $session->rate_paisa_per_minute;

        return $remaining < $threshold;
    }

    /** @return array<string, bool> */
    private function capabilities(ConsultationSession $session, ?string $viewerRole): array
    {
        $state = $session->state;
        $participant = in_array($viewerRole, ['customer', 'astrologer'], true);

        return [
            'accept' => $viewerRole === 'astrologer' && $state === ConsultationSession::REQUESTED,
            'reject' => $viewerRole === 'astrologer' && $state === ConsultationSession::REQUESTED,
            'cancel' => $participant && in_array($state, [ConsultationSession::REQUESTED, ConsultationSession::ACCEPTED, ConsultationSession::CONNECTING], true),
            'connect' => $participant && $state === ConsultationSession::ACCEPTED,
            'activate' => $participant && in_array($state, [ConsultationSession::ACCEPTED, ConsultationSession::CONNECTING], true),
            'end' => $participant && $state === ConsultationSession::ACTIVE,
            'chat' => $participant && in_array($state, [ConsultationSession::CONNECTING, ConsultationSession::ACTIVE], true),
            'rtc_token' => $participant
                && in_array($session->request?->type, ['audio', 'video'], true)
                && in_array($state, [ConsultationSession::ACCEPTED, ConsultationSession::CONNECTING, ConsultationSession::ACTIVE], true)
                && $this->config->agoraConfigured(),
            'review' => $viewerRole === 'customer' && $state === ConsultationSession::COMPLETED && $session->review === null,
            'dispute' => $viewerRole === 'customer' && $state === ConsultationSession::COMPLETED,
        ];
    }
}
