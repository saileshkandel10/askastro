<?php

namespace App\Http\Controllers\Web\Profile;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAddressRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\ProfileResource;
use App\Http\Resources\UserAddressResource;
use App\Modules\Identity\Models\UserAddress;
use App\Modules\Identity\Models\UserConsent;
use App\Modules\Identity\Services\ProfileService;
use App\Modules\Platform\Models\Country;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Own-profile backend for the Stage 3 profile UI. Props:
 * profile (ProfileResource), addresses (UserAddressResource[]),
 * consents (current state list), countries (active, for selects).
 */
class ProfileController extends Controller
{
    public function __construct(private readonly ProfileService $profiles) {}

    public function show(Request $request): Response
    {
        $user = $request->user()->load(['roles', 'profile']);

        return Inertia::render('Profile/Show', [
            'layout' => $user->hasRole('astrologer') ? 'astrologer' : 'customer',
            'devicesUrl' => '/profile/devices',
            'profileBaseUrl' => '/profile',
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
        ]);
    }

    public function addresses(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Profile/Addresses', [
            'layout' => $user->hasRole('astrologer') ? 'astrologer' : 'customer',
            'addresses' => UserAddressResource::collection(
                $user->addresses()->orderByDesc('is_default')->orderBy('id')->get(),
            )->resolve($request),
            'countries' => Country::active()->get(['id', 'name', 'iso2', 'phone_code'])
                ->map(fn (Country $c) => [
                    'id' => $c->id, 'name' => $c->name,
                    'iso2' => $c->iso2, 'phone_code' => $c->phone_code,
                ])->all(),
            'profileBaseUrl' => '/profile',
        ]);
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $this->profiles->updateProfile($request->user(), $request->validated());

        if ($request->filled('locale')) {
            $request->session()->put('locale', $request->validated('locale'));
        }

        return back()->with('success', __('app.profile.updated'));
    }

    public function updateAvatar(Request $request): RedirectResponse
    {
        $request->validate([
            'avatar' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ]);

        $this->profiles->updateAvatar($request->user(), $request->file('avatar'));

        return back()->with('success', __('app.profile.avatar_updated'));
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $this->profiles->changePassword(
            $request->user(),
            $data['current_password'],
            $data['password'],
        );

        return back()->with('success', __('app.profile.password_updated'));
    }

    public function storeAddress(StoreAddressRequest $request): RedirectResponse
    {
        $this->profiles->createAddress($request->user(), $request->validated());

        return back()->with('success', __('app.profile.address_saved'));
    }

    public function updateAddress(StoreAddressRequest $request, UserAddress $address): RedirectResponse
    {
        $this->authorize('update', $address);
        $this->profiles->updateAddress($address, $request->validated());

        return back()->with('success', __('app.profile.address_saved'));
    }

    public function destroyAddress(Request $request, UserAddress $address): RedirectResponse
    {
        $this->authorize('delete', $address);
        $this->profiles->deleteAddress($address);

        return back()->with('success', __('app.profile.address_deleted'));
    }

    public function updateConsents(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'consents' => ['required', 'array'],
            'consents.*' => ['boolean'],
        ]);

        $consents = array_intersect_key($data['consents'], array_flip(UserConsent::TYPES));
        $this->profiles->updateConsents(
            $request->user(), $consents, $request->ip(), $request->userAgent(),
        );

        return back()->with('success', __('app.profile.consent_updated'));
    }
}
