<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Terms acceptance is required on the web form; API clients may send
     * terms=true to record consent (recorded either way when present).
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32', 'unique:users,phone'],
            'locale' => ['sometimes', Rule::in(config('askastro.locales', ['en']))],
            'terms' => $this->is('api/*')
                ? ['sometimes', 'boolean']
                : ['required', 'accepted'],
            'device_name' => ['sometimes', 'string', 'max:255'],
            'referral_code' => ['sometimes', 'nullable', 'string', 'max:32'],
        ];
    }
}
