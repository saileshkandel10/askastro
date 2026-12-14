<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\StoreAddressRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\ProfileResource;
use App\Http\Resources\UserAddressResource;
use App\Modules\Identity\Models\UserAddress;
use App\Modules\Identity\Models\UserConsent;
use App\Modules\Identity\Services\ProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

class ProfileController extends ApiController
{
    public function __construct(private readonly ProfileService $profiles) {}

    public function show(Request $request): JsonResponse
    {
        $user = $request->user()->load(['roles', 'profile']);

        return $this->success([
            'profile' => (new ProfileResource($user))->resolve($request),
            'addresses' => UserAddressResource::collection(
                $user->addresses()->orderByDesc('is_default')->orderBy('id')->get(),
            )->resolve($request),
            'consents' => $this->profiles->currentConsents($user),
        ]);
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $this->profiles->updateProfile($request->user(), $request->validated());

        return $this->success(
            ['profile' => (new ProfileResource($user))->resolve($request)],
            message: __('app.profile.updated'),
        );
    }

    public function updateAvatar(Request $request): JsonResponse
    {
        $request->validate([
            'avatar' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ]);

        $user = $this->profiles->updateAvatar($request->user(), $request->file('avatar'));

        return $this->success(
            ['profile' => (new ProfileResource($user))->resolve($request)],
            message: __('app.profile.avatar_updated'),
        );
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $this->profiles->changePassword(
            $request->user(), $data['current_password'], $data['password'],
        );

        return $this->success(message: __('app.profile.password_updated'));
    }

    public function addresses(Request $request): JsonResponse
    {
        return $this->success([
            'addresses' => UserAddressResource::collection(
                $request->user()->addresses()->orderByDesc('is_default')->orderBy('id')->get(),
            )->resolve($request),
        ]);
    }

    public function storeAddress(StoreAddressRequest $request): JsonResponse
    {
        $address = $this->profiles->createAddress($request->user(), $request->validated());

        return $this->success(
            ['address' => (new UserAddressResource($address))->resolve($request)],
            message: __('app.profile.address_saved'),
            status: 201,
        );
    }

    public function updateAddress(StoreAddressRequest $request, UserAddress $address): JsonResponse
    {
        $this->authorize('update', $address);
        $address = $this->profiles->updateAddress($address, $request->validated());

        return $this->success(
            ['address' => (new UserAddressResource($address))->resolve($request)],
            message: __('app.profile.address_saved'),
        );
    }

    public function destroyAddress(Request $request, UserAddress $address): JsonResponse
    {
        $this->authorize('delete', $address);
        $this->profiles->deleteAddress($address);

        return $this->success(message: __('app.profile.address_deleted'));
    }

    public function consents(Request $request): JsonResponse
    {
        return $this->success([
            'consents' => $this->profiles->currentConsents($request->user()),
        ]);
    }

    public function updateConsents(Request $request): JsonResponse
    {
        $data = $request->validate([
            'consents' => ['required', 'array'],
            'consents.*' => ['boolean'],
        ]);

        $consents = array_intersect_key($data['consents'], array_flip(UserConsent::TYPES));

        return $this->success([
            'consents' => $this->profiles->updateConsents(
                $request->user(), $consents, $request->ip(), $request->userAgent(),
            ),
        ], message: __('app.profile.consent_updated'));
    }
}
