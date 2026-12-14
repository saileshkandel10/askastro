<?php

namespace App\Http\Controllers\Concerns;

use App\Modules\Consultations\Exceptions\AgoraNotConfiguredException;
use App\Modules\Consultations\Exceptions\ConsultationStateException;
use App\Modules\Finance\Exceptions\InsufficientFundsException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Web consultation actions are content-negotiated: Inertia visits get a
 * redirect + flash, XHR/fetch calls (Accept: application/json) get the
 * same {success, data} / {success:false, error:{code,message}} envelope
 * as API v1. Domain exceptions map consistently on both:
 * ConsultationStateException 422, InsufficientFundsException 422
 * (localized), AgoraNotConfiguredException 503, Authorization 403.
 * ValidationException is left to Laravel (422 JSON / redirect errors).
 */
trait RespondsToConsultationActions
{
    /**
     * @param  callable(): mixed  $work  returns the JSON data payload
     * @param  null|callable(mixed): string  $redirectTo  URL for Inertia success
     */
    protected function consultationAction(Request $request, callable $work, string $successMessage, ?callable $redirectTo = null, int $status = 200): JsonResponse|RedirectResponse
    {
        try {
            $data = $work();
        } catch (ConsultationStateException $e) {
            return $this->consultationError($request, 'consultation_state', $e->getMessage(), 422);
        } catch (InsufficientFundsException) {
            return $this->consultationError($request, 'insufficient_funds', __('app.consultation.insufficient_balance'), 422);
        } catch (AgoraNotConfiguredException) {
            return $this->consultationError($request, 'agora_not_configured', __('app.consultation.agora_not_configured'), 503);
        } catch (AuthorizationException $e) {
            return $this->consultationError($request, 'forbidden', $e->getMessage() ?: __('app.consultation.not_participant'), 403);
        }

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'data' => $data, 'message' => $successMessage], $status);
        }

        $redirect = $redirectTo !== null ? redirect()->to($redirectTo($data)) : back();

        return $redirect->with('success', $successMessage);
    }

    /** XHR-only endpoint: always the JSON envelope. */
    protected function consultationJson(Request $request, callable $work, int $status = 200): JsonResponse
    {
        try {
            $data = $work();
        } catch (ConsultationStateException $e) {
            return $this->jsonError('consultation_state', $e->getMessage(), 422);
        } catch (InsufficientFundsException) {
            return $this->jsonError('insufficient_funds', __('app.consultation.insufficient_balance'), 422);
        } catch (AgoraNotConfiguredException) {
            return $this->jsonError('agora_not_configured', __('app.consultation.agora_not_configured'), 503);
        } catch (AuthorizationException $e) {
            return $this->jsonError('forbidden', $e->getMessage() ?: __('app.consultation.not_participant'), 403);
        }

        return response()->json(['success' => true, 'data' => $data], $status);
    }

    protected function consultationError(Request $request, string $code, string $message, int $status): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return $this->jsonError($code, $message, $status);
        }

        return back()->withErrors(['consultation' => $message])->with('error', $message);
    }

    protected function jsonError(string $code, string $message, int $status): JsonResponse
    {
        return response()->json([
            'success' => false,
            'error' => ['code' => $code, 'message' => $message],
        ], $status);
    }
}
