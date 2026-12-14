<?php

namespace App\Modules\Live\Support;

use App\Modules\Consultations\Exceptions\AgoraNotConfiguredException;
use App\Modules\Finance\Exceptions\InsufficientFundsException;
use App\Modules\Live\Exceptions\LiveStateException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Content-negotiated responses for live/gift actions, mirroring
 * RespondsToConsultationActions: Inertia visits get redirect + flash,
 * XHR/fetch and API calls get the {success, data} /
 * {success:false, error:{code,message}} envelope. Agora unconfigured
 * is an honest 503 feature_unavailable (chat/gifts unaffected).
 */
trait RespondsToLiveActions
{
    /**
     * @param  callable(): mixed  $work
     * @param  null|callable(mixed): string  $redirectTo
     */
    protected function liveAction(Request $request, callable $work, string $successMessage, ?callable $redirectTo = null, int $status = 200): JsonResponse|RedirectResponse
    {
        try {
            $data = $work();
        } catch (LiveStateException $e) {
            return $this->liveError($request, 'live_state', $e->getMessage(), 422);
        } catch (InsufficientFundsException) {
            return $this->liveError($request, 'insufficient_funds', __('app.gifts.insufficient_balance'), 422);
        } catch (AgoraNotConfiguredException) {
            return $this->liveError($request, 'feature_unavailable', __('app.live.video_unavailable'), 503);
        } catch (AuthorizationException $e) {
            return $this->liveError($request, 'forbidden', $e->getMessage() ?: __('app.live.forbidden'), 403);
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['success' => true, 'data' => $data, 'message' => $successMessage], $status);
        }

        $redirect = $redirectTo !== null ? redirect()->to($redirectTo($data)) : back();

        return $redirect->with('success', $successMessage);
    }

    /** XHR/API-only endpoint: always the JSON envelope. */
    protected function liveJson(Request $request, callable $work, int $status = 200): JsonResponse
    {
        try {
            $data = $work();
        } catch (LiveStateException $e) {
            return $this->liveJsonError('live_state', $e->getMessage(), 422);
        } catch (InsufficientFundsException) {
            return $this->liveJsonError('insufficient_funds', __('app.gifts.insufficient_balance'), 422);
        } catch (AgoraNotConfiguredException) {
            return $this->liveJsonError('feature_unavailable', __('app.live.video_unavailable'), 503);
        } catch (AuthorizationException $e) {
            return $this->liveJsonError('forbidden', $e->getMessage() ?: __('app.live.forbidden'), 403);
        }

        return response()->json(['success' => true, 'data' => $data], $status);
    }

    protected function liveError(Request $request, string $code, string $message, int $status): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return $this->liveJsonError($code, $message, $status);
        }

        return back()->withErrors(['live' => $message])->with('error', $message);
    }

    protected function liveJsonError(string $code, string $message, int $status): JsonResponse
    {
        return response()->json([
            'success' => false,
            'error' => ['code' => $code, 'message' => $message],
        ], $status);
    }
}
