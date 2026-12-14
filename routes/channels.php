<?php

use App\Modules\Consultations\Models\ConsultationSession;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

/*
 * Consultation workspace channel: private-consultation.{sessionUuid}
 * Participants only. Staff holding consultations.messages.view may also
 * subscribe for read-only oversight (message/state events).
 *
 * Known limitation: Laravel/Reverb channel authorization cannot make a
 * subscriber read-only — anyone authorized on a private channel can also
 * send client whispers (e.g. a fake `typing` event). Whispers are
 * cosmetic only (typing/presence hints); all state, chat and billing
 * truth flows through authenticated HTTP endpoints, so an admin whisper
 * cannot affect the session. Admin message-content access over HTTP is
 * audit-logged; passive channel subscription is not (documented risk,
 * accepted for support oversight).
 */
Broadcast::channel('consultation.{uuid}', function ($user, string $uuid) {
    $session = ConsultationSession::query()
        ->with('astrologerProfile')
        ->where('uuid', $uuid)
        ->first();
    if ($session === null) {
        return false;
    }

    return $user->id === $session->customer_id
        || $user->id === $session->astrologerProfile?->user_id
        || $session->participants()->where('user_id', $user->id)->exists()
        || $user->hasPermission('consultations.messages.view');
});

use App\Modules\Live\Models\LiveSession;

/*
 * Live room channel: private-live.{id}. Any authenticated user may
 * subscribe unless banned from that room; guests use HTTP polling
 * (state endpoint). Events: live.message-sent, live.gift-sent,
 * live.state-changed. Broadcast is best-effort — polling is truth.
 */
Broadcast::channel('live.{id}', function ($user, string $id) {
    $session = LiveSession::query()->find($id);
    if ($session === null) {
        return false;
    }

    return ! $session->bans()
        ->where('user_id', $user->id)
        ->where('type', 'ban')
        ->active()
        ->exists();
});
