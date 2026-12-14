<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Admin create/update feature flag (web + API). */
class AdminFeatureFlagRequest extends FormRequest
{
    public function authorize(): bool
    {
        $permission = $this->route('featureFlag') ? 'feature-flags.update' : 'feature-flags.create';

        return $this->user()?->hasPermission($permission) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $flagId = $this->route('featureFlag')?->id;

        return [
            'key' => ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_]*$/',
                Rule::unique('feature_flags', 'key')->ignore($flagId)],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_enabled' => ['sometimes', 'boolean'],
            'rollout_percentage' => ['nullable', 'integer', 'min:0', 'max:100'],
        ];
    }
}
