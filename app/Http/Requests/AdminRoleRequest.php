<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Admin create/update role with permission sync (web + API). */
class AdminRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $permission = $this->route('role') ? 'roles.update' : 'roles.create';

        return $this->user()?->hasPermission($permission) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $roleId = $this->route('role')?->id;

        return [
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['required', 'string', 'max:64', 'regex:/^[a-z][a-z0-9_-]*$/',
                Rule::unique('roles', 'slug')->ignore($roleId)],
            'description' => ['nullable', 'string', 'max:1000'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'exists:permissions,slug'],
        ];
    }
}
