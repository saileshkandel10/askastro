<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Identity\Models\UserAddress;
use App\Modules\Identity\Models\UserConsent;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Own-profile business logic shared by web + API profile endpoints. */
class ProfileService
{
    /**
     * @param  array<string, mixed>  $data  validated input
     */
    public function updateProfile(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data): User {
            $userFields = array_intersect_key($data, array_flip(['name', 'phone', 'locale']));
            if ($userFields !== []) {
                // Changing phone number invalidates its verification.
                if (array_key_exists('phone', $userFields) && $userFields['phone'] !== $user->phone) {
                    $user->forceFill(['phone_verified_at' => null]);
                }
                $user->fill($userFields)->save();
            }

            $profileFields = array_intersect_key($data, array_flip([
                'first_name', 'last_name', 'display_name', 'gender',
                'date_of_birth', 'bio', 'country_id', 'timezone', 'locale',
            ]));
            if ($profileFields !== []) {
                $user->profile()->updateOrCreate(['user_id' => $user->id], $profileFields);
            }

            return $user->fresh()->load(['roles', 'profile']);
        });
    }

    public function updateAvatar(User $user, UploadedFile $file): User
    {
        $path = $file->store('avatars/'.$user->id, 'public');
        $old = $user->avatar_path;

        $user->forceFill(['avatar_path' => $path])->save();
        $user->profile()->updateOrCreate(['user_id' => $user->id], ['avatar_path' => $path]);

        if ($old && $old !== $path) {
            Storage::disk('public')->delete($old);
        }

        return $user->fresh()->load(['roles', 'profile']);
    }

    /** @param array<string, mixed> $data */
    public function createAddress(User $user, array $data): UserAddress
    {
        return DB::transaction(function () use ($user, $data): UserAddress {
            $isDefault = (bool) ($data['is_default'] ?? false)
                || ! $user->addresses()->exists();
            if ($isDefault) {
                $user->addresses()->update(['is_default' => false]);
            }

            return $user->addresses()->create([...$data, 'is_default' => $isDefault]);
        });
    }

    /** @param array<string, mixed> $data */
    public function updateAddress(UserAddress $address, array $data): UserAddress
    {
        return DB::transaction(function () use ($address, $data): UserAddress {
            if (! empty($data['is_default'])) {
                $address->user->addresses()->whereKeyNot($address->id)
                    ->update(['is_default' => false]);
            }
            $address->fill($data)->save();

            return $address->fresh();
        });
    }

    public function deleteAddress(UserAddress $address): void
    {
        DB::transaction(function () use ($address): void {
            $wasDefault = (bool) $address->is_default;
            $user = $address->user;
            $address->delete();

            if ($wasDefault) {
                $next = $user->addresses()->latest('id')->first();
                $next?->forceFill(['is_default' => true])->save();
            }
        });
    }

    /**
     * Record consent choices (append-only history: a new row per change,
     * latest row per type is the current state).
     *
     * @param  array<string, bool>  $consents  consent_type => granted
     * @return list<array{consent_type: string, granted: bool, version: ?string, granted_at: ?string, revoked_at: ?string}>
     */
    public function updateConsents(User $user, array $consents, ?string $ip = null, ?string $userAgent = null): array
    {
        foreach ($consents as $type => $granted) {
            UserConsent::create([
                'user_id' => $user->id,
                'consent_type' => $type,
                'version' => (string) config('askastro.consent_version', '1.0'),
                'granted' => (bool) $granted,
                'ip_address' => $ip,
                'user_agent' => $userAgent,
                'granted_at' => $granted ? now() : null,
                'revoked_at' => $granted ? null : now(),
            ]);
        }

        return $this->currentConsents($user);
    }

    /** @return list<array{consent_type: string, granted: bool, version: ?string, granted_at: ?string, revoked_at: ?string}> */
    public function currentConsents(User $user): array
    {
        $latest = $user->consents()->orderByDesc('id')->get()
            ->unique('consent_type')->keyBy('consent_type');

        return collect(UserConsent::TYPES)->map(function (string $type) use ($latest): array {
            $row = $latest->get($type);

            return [
                'consent_type' => $type,
                'granted' => (bool) ($row?->granted ?? false),
                'version' => $row?->version,
                'granted_at' => $row?->granted_at?->toIso8601String(),
                'revoked_at' => $row?->revoked_at?->toIso8601String(),
            ];
        })->all();
    }

    /** @throws ValidationException */
    public function changePassword(User $user, string $currentPassword, string $newPassword): void
    {
        if (! Hash::check($currentPassword, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => [__('auth.password')],
            ]);
        }

        $user->forceFill(['password' => Hash::make($newPassword)])->save();
        // Final-audit fix: revoke API tokens on password change (web flow
        // previously left 30-day Sanctum tokens valid; API flow already did).
        $user->tokens()->delete();
    }
}
