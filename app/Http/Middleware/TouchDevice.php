<?php

namespace App\Http\Middleware;

use App\Modules\Identity\Models\UserDevice;
use App\Modules\Identity\Services\DeviceTrackingService;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lightweight device last-seen tracking + web revocation enforcement.
 * Web: session carries device_id (set at login); a revoked device is
 * logged out on its next request (works for any session driver).
 * API: the Sanctum token's device row is touched. Writes at most once
 * per 5 minutes per device (DeviceTrackingService::touch).
 */
class TouchDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $this->touch($request);
        } catch (QueryException) {
            // Devices table not migrated yet (fresh install): never block.
        }

        return $next($request);
    }

    private function touch(Request $request): void
    {
        $service = app(DeviceTrackingService::class);

        if ($request->hasSession() && $request->user() !== null) {
            $deviceId = $request->session()->get('device_id');
            if ($deviceId) {
                $device = UserDevice::query()
                    ->where('user_id', $request->user()->id)->find($deviceId);
                if ($device !== null && $device->isRevoked()) {
                    Auth::guard('web')->logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                    throw new HttpResponseException(redirect()->route('login'));
                }
                if ($device !== null) {
                    $service->touch($device, $request);
                }
            }

            return;
        }

        $apiUser = $request->user('sanctum');
        $token = $apiUser?->currentAccessToken();
        if ($apiUser !== null && $token !== null && isset($token->id)) {
            $device = UserDevice::query()
                ->where('user_id', $apiUser->id)
                ->where('sanctum_token_id', $token->id)->first();
            if ($device !== null && ! $device->isRevoked()) {
                $service->touch($device, $request);
            }
        }
    }
}
