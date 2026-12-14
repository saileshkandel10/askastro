<?php

namespace App\Http\Controllers\Web\Profile;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserDeviceResource;
use App\Modules\Identity\Models\UserDevice;
use App\Modules\Identity\Services\DeviceTrackingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Devices/sessions page backend (Stage 3 polishes the UI).
 * Prop: devices = UserDeviceResource[] with is_current flag.
 */
class DeviceController extends Controller
{
    public function __construct(private readonly DeviceTrackingService $devices) {}

    public function index(Request $request): Response
    {
        $currentId = $request->session()->get('device_id');
        $devices = $this->devices->listFor($request->user())
            ->each(function (UserDevice $d) use ($currentId): void {
                $d->is_current = (int) $d->id === (int) $currentId;
            });

        return Inertia::render('Profile/Devices', [
            'layout' => $request->user()->hasRole('astrologer') ? 'astrologer' : 'customer',
            'profileBaseUrl' => '/profile',
            'devices' => UserDeviceResource::collection($devices)->resolve($request),
        ]);
    }

    public function destroy(Request $request, UserDevice $device): RedirectResponse
    {
        $this->authorize('delete', $device);
        $this->devices->revoke($device);

        return back()->with('success', __('auth.devices.revoked'));
    }

    public function logoutOthers(Request $request): RedirectResponse
    {
        $data = $request->validate(['password' => ['required', 'string']]);

        if (! Hash::check($data['password'], $request->user()->password)) {
            throw ValidationException::withMessages(['password' => [__('auth.password')]]);
        }

        $this->devices->revokeOthers(
            $request->user(),
            currentSessionId: $request->session()->getId(),
            currentDeviceId: $request->session()->get('device_id')
                ? (int) $request->session()->get('device_id') : null,
        );

        return back()->with('success', __('auth.devices.logout_others_done'));
    }

    public function destroyToken(Request $request, int $token): RedirectResponse
    {
        $deleted = $request->user()->tokens()->whereKey($token)->delete();
        abort_unless($deleted > 0, 404);

        $request->user()->devices()->where('sanctum_token_id', $token)
            ->update(['revoked_at' => now()]);

        return back()->with('success', __('auth.devices.token_revoked'));
    }
}
