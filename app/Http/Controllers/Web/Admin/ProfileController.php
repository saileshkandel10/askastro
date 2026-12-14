<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProfileResource;
use App\Http\Resources\UserAddressResource;
use App\Http\Resources\UserDeviceResource;
use App\Modules\Identity\Services\DeviceTrackingService;
use App\Modules\Identity\Services\ProfileService;
use App\Modules\Platform\Models\Country;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin's own profile inside the admin layout. Mutations reuse the shared
 * profile/device controllers (routes point at them); this controller only
 * renders the same pages with the admin chrome.
 */
class ProfileController extends Controller
{
    public function __construct(
        private readonly ProfileService $profiles,
        private readonly DeviceTrackingService $devices,
    ) {}

    public function show(Request $request): Response
    {
        $user = $request->user()->load(['roles', 'profile']);
        $currentId = $request->session()->get('device_id');
        $devices = $this->devices->listFor($user)
            ->each(fn ($d) => $d->is_current = (int) $d->id === (int) $currentId);

        return Inertia::render('Profile/Show', [
            'layout' => 'admin',
            'profile' => (new ProfileResource($user))->resolve($request),
            'addresses' => UserAddressResource::collection(
                $user->addresses()->orderByDesc('is_default')->orderBy('id')->get(),
            )->resolve($request),
            'consents' => $this->profiles->currentConsents($user),
            'countries' => Country::active()->get(['id', 'name', 'iso2', 'phone_code'])
                ->map(fn (Country $c) => [
                    'id' => $c->id, 'name' => $c->name,
                    'iso2' => $c->iso2, 'phone_code' => $c->phone_code,
                ])->all(),
            'devices' => UserDeviceResource::collection($devices)->resolve($request),
            'devicesUrl' => '/admin/profile/devices',
            'profileBaseUrl' => '/admin/profile',
        ]);
    }

    public function devices(Request $request): Response
    {
        $currentId = $request->session()->get('device_id');
        $devices = $this->devices->listFor($request->user())
            ->each(fn ($d) => $d->is_current = (int) $d->id === (int) $currentId);

        return Inertia::render('Profile/Devices', [
            'layout' => 'admin',
            'devices' => UserDeviceResource::collection($devices)->resolve($request),
            'profileBaseUrl' => '/admin/profile',
        ]);
    }
}
