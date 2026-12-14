<?php

namespace App\Http\Controllers\Api\V1\Consultations;

use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Consultations\Rtc\AgoraProvider;
use App\Modules\Consultations\Services\CallEventService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Agora notification webhook: POST /api/v1/webhooks/agora
 *
 * - No notification secret configured => 503 (unsigned notifications are
 *   never accepted).
 * - Signature: HMAC-SHA256(raw body, secret) hex in Agora-Signature or
 *   Agora-Signature-V2 (see AgoraProvider::verifyNotificationSignature).
 * - Events are recorded idempotently by provider event id and never
 *   affect billing directly.
 */
class AgoraWebhookController extends ApiController
{
    public function __construct(
        private readonly AgoraProvider $agora,
        private readonly CallEventService $callEvents,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        if (! $this->agora->notificationSecretConfigured()) {
            return $this->error('agora_not_configured', __('app.consultation.agora_webhook_not_configured'), 503);
        }

        $rawBody = $request->getContent();
        $valid = $this->agora->verifyNotificationSignature(
            $rawBody,
            $request->header('Agora-Signature'),
            $request->header('Agora-Signature-V2'),
        );
        if (! $valid) {
            return $this->error('invalid_signature', __('app.consultation.webhook_signature_invalid'), 401);
        }

        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            return $this->error('invalid_payload', __('app.consultation.webhook_payload_invalid'), 400);
        }

        $event = $this->callEvents->recordWebhook($payload);

        return $this->success([
            'received' => true,
            'recorded' => $event !== null,
            'duplicate' => $event !== null && ! $event->wasRecentlyCreated,
        ]);
    }
}
