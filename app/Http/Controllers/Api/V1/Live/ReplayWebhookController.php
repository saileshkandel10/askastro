<?php

namespace App\Http\Controllers\Api\V1\Live;

use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Live\Models\LiveSession;
use App\Modules\Live\Support\LiveConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Recording-provider replay webhook (stub adapter point).
 *
 * No recording provider is configured yet: until an admin sets the
 * encrypted live.replay_webhook_secret setting this returns an honest
 * 503 feature_unavailable and attaches nothing. When configured, the
 * provider must send HMAC-SHA256(raw body, secret) hex in the
 * X-Live-Signature header; payload:
 *   {live_session_id|channel_name|recording_provider_id,
 *    replay_url, replay_visibility?}
 * The session must already be ended. Replays can always be attached
 * manually by host/admin instead.
 */
class ReplayWebhookController extends ApiController
{
    public function __construct(
        private readonly LiveConfig $config,
        private readonly AuditLogger $audit,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $secret = $this->config->replayWebhookSecret();
        if ($secret === '') {
            return $this->error('feature_unavailable', __('app.live.replay_webhook_unconfigured'), 503);
        }

        $expected = hash_hmac('sha256', $request->getContent(), $secret);
        $signature = strtolower(trim((string) $request->header('X-Live-Signature', '')));
        if ($signature === '' || ! hash_equals($expected, $signature)) {
            return $this->error('invalid_signature', 'Invalid webhook signature.', 401);
        }

        $data = $request->validate([
            'live_session_id' => ['nullable', 'integer'],
            'channel_name' => ['nullable', 'string', 'max:255'],
            'recording_provider_id' => ['nullable', 'string', 'max:255'],
            'replay_url' => ['required', 'url', 'max:1000'],
            'replay_visibility' => ['nullable', Rule::in(LiveSession::REPLAY_VISIBILITIES)],
        ]);

        $session = LiveSession::query()
            ->when($data['live_session_id'] ?? null, fn ($q, $id) => $q->where('id', $id))
            ->when($data['channel_name'] ?? null, fn ($q, $c) => $q->where('channel_name', $c))
            ->when($data['recording_provider_id'] ?? null, fn ($q, $r) => $q->where('recording_provider_id', $r))
            ->first();

        if ($session === null) {
            return $this->error('not_found', 'Live session not found.', 404);
        }
        if ($session->status !== LiveSession::ENDED) {
            return $this->error('live_state', __('app.live.replay_only_ended'), 422);
        }

        $session->update([
            'replay_url' => $data['replay_url'],
            'replay_visibility' => $data['replay_visibility'] ?? $session->replay_visibility,
            'recording_provider_id' => $data['recording_provider_id'] ?? $session->recording_provider_id,
        ]);
        $this->audit->log('live.replay_attached_webhook', $session, [
            'new' => ['replay_visibility' => $session->replay_visibility],
        ]);

        return $this->success(['live_session_id' => $session->id, 'replay_attached' => true]);
    }
}
