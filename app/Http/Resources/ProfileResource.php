<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Own-profile shape shared by web Inertia props and API v1. */
class ProfileResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $profile = $this->profile;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'phone_verified_at' => $this->phone_verified_at?->toIso8601String(),
            'email_verified_at' => $this->email_verified_at?->toIso8601String(),
            'locale' => $this->locale,
            'status' => $this->status?->value,
            'avatar_path' => $this->avatar_path,
            'avatar_url' => $this->avatarUrl(),
            'roles' => $this->roleSlugs(),
            'permissions' => $this->permissionSlugs(),
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'profile' => $profile ? [
                'first_name' => $profile->first_name,
                'last_name' => $profile->last_name,
                'display_name' => $profile->display_name,
                'gender' => $profile->gender,
                'date_of_birth' => $profile->date_of_birth?->toDateString(),
                'bio' => $profile->bio,
                'avatar_path' => $profile->avatar_path,
                'country_id' => $profile->country_id,
                'timezone' => $profile->timezone,
                'locale' => $profile->locale,
            ] : null,
        ];
    }
}
