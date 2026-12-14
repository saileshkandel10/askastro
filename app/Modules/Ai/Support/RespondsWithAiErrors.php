<?php

namespace App\Modules\Ai\Support;

use App\Modules\Ai\Exceptions\AiLimitExceededException;
use App\Modules\Ai\Exceptions\AiNotConfiguredException;
use App\Modules\Ai\Exceptions\AiProviderException;
use App\Modules\Finance\Exceptions\InsufficientFundsException;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;

/**
 * Shared JSON envelope + error mapping for AI web/API endpoints:
 * { success, data } / { success: false, error: { code, message } }.
 * 503 feature_unavailable, 402 insufficient_balance, 429 daily cap,
 * 502 provider_error, 422 validation-style argument errors.
 */
trait RespondsWithAiErrors
{
    protected function aiSuccess(mixed $data = null, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data], $status);
    }

    protected function aiError(string $code, string $message, int $status): JsonResponse
    {
        return response()->json([
            'success' => false,
            'error' => ['code' => $code, 'message' => $message],
        ], $status);
    }

    protected function aiException(\Throwable $e): JsonResponse
    {
        return match (true) {
            $e instanceof AiNotConfiguredException => $this->aiError(
                'feature_unavailable',
                __('app.ai.unavailable_body') !== 'app.ai.unavailable_body'
                    ? __('app.ai.unavailable_body') : $e->getMessage(),
                503,
            ),
            $e instanceof InsufficientFundsException => $this->aiError(
                'insufficient_balance',
                __('app.ai.insufficient_balance') !== 'app.ai.insufficient_balance'
                    ? __('app.ai.insufficient_balance')
                    : 'Insufficient wallet balance. Please recharge your wallet.',
                402,
            ),
            $e instanceof AiLimitExceededException => $this->aiError($e->errorCode, $e->getMessage(), 429),
            $e instanceof AiProviderException => $this->aiError($e->errorCode, $e->getMessage(), $e->httpStatus),
            $e instanceof InvalidArgumentException => $this->aiError('validation_error', $e->getMessage(), 422),
            default => throw $e,
        };
    }

    /**
     * SSE response: `data: {"delta": "..."}` chunks, then a final
     * `data: {"done": true, "message_id": ..., "assistant_message": {...},
     * "usage": {...}}`. Domain errors after streaming starts are emitted
     * as `data: {"error": {"code": ..., "message": ...}, "status": ...}`;
     * controllers pre-check availability so unconfigured still gets a
     * plain 503 JSON envelope before any streaming.
     *
     * @param  callable(callable(string): void): array  $callback
     */
    protected function aiStream(callable $callback): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        return response()->stream(function () use ($callback) {
            $emit = function (array $payload) {
                echo 'data: '.json_encode($payload, JSON_UNESCAPED_UNICODE)."\n\n";
                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
            };
            try {
                $result = $callback(fn (string $delta) => $emit(['delta' => $delta]));
                $emit([
                    'done' => true,
                    'message_id' => $result['assistant_message']->id,
                    'user_message' => $result['user_message']->toPublicArray(),
                    'assistant_message' => $result['assistant_message']->toPublicArray(),
                    'usage' => $result['usage'],
                ]);
            } catch (AiNotConfiguredException|InsufficientFundsException|AiLimitExceededException|AiProviderException|InvalidArgumentException $e) {
                $response = $this->aiException($e);
                $emit([
                    'error' => $response->getData(true)['error'] ?? ['code' => 'provider_error', 'message' => $e->getMessage()],
                    'status' => $response->getStatusCode(),
                ]);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /** Run a send and map domain exceptions to the envelope. */
    protected function aiSend(callable $callback): JsonResponse
    {
        try {
            $result = $callback();
        } catch (AiNotConfiguredException|InsufficientFundsException|AiLimitExceededException|AiProviderException|InvalidArgumentException $e) {
            return $this->aiException($e);
        }

        return $this->aiSuccess([
            'user_message' => $result['user_message']->toPublicArray(),
            'assistant_message' => $result['assistant_message']->toPublicArray(),
            'usage' => $result['usage'],
        ], 201);
    }
}
