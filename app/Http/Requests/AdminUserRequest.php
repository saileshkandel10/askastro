<?php

namespace App\Http\Requests;

use App\Modules\Identity\Enums\UserStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Admin create/update user (web panel + API v1 share validation). */
class AdminUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        $permission = $this->route('user') ? 'users.update' : 'users.create';

        return $this->user()?->hasPermission($permission) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $userId = $this->route('user')?->id;
        $creating = $userId === null;

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userId)],
            'phone' => ['nullable', 'string', 'max:32', Rule::unique('users', 'phone')->ignore($userId)],
            'password' => [$creating ? 'required' : 'nullable', 'confirmed', Password::min(8)],
            'locale' => ['nullable', Rule::in(config('askastro.locales', ['en']))],
            'status' => ['required', Rule::enum(UserStatus::class)],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', 'exists:roles,slug'],
        ];
    }
}
