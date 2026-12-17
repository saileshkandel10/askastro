<?php

namespace App\Http\Requests;

use App\Modules\Settings\Models\Setting;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Grouped configuration-center update. Editable keys are exactly the
 * seeded setting rows; each value is validated/coerced by its stored type
 * (boolean/integer/decimal/json/image/file/string/text). Encrypted fields
 * are write-only: blank keeps the existing secret (handled in
 * SettingsService::updateMany). Unknown keys are rejected.
 */
class UpdateSettingsRequest extends FormRequest
{
    /** Phase 1 keys, kept for backwards compatibility. */
    public const ALLOWED = [
        'platform.name',
        'platform.default_locale',
        'platform.default_currency',
        'platform.timezone',
        'commission.default_percent',
    ];

    public function authorize(): bool
    {
        return $this->user()?->can('update', Setting::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $settings = (array) $this->input('settings', []);
        $types = app(SettingsService::class)->types();

        foreach ($settings as $key => $value) {
            if ($value instanceof UploadedFile || $value === null) {
                continue;
            }
            $settings[$key] = match ($types[$key] ?? 'string') {
                'boolean' => is_string($value)
                    ? filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $value
                    : $value,
                'integer' => is_string($value) && is_numeric($value) ? (int) $value : $value,
                'decimal' => is_string($value) && is_numeric($value) ? $value + 0 : $value,
                'json' => is_string($value) ? (json_decode($value, true) ?? $value) : $value,
                default => $value,
            };
        }

        // Files stay in the files bag so image/file validation sees them;
        // merging them into input would shadow the upload.
        $this->merge(['settings' => array_filter(
            $settings,
            fn ($value) => ! $value instanceof UploadedFile,
        )]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = ['settings' => ['required', 'array', 'min:1']];
        $types = app(SettingsService::class)->types();

        foreach ((array) ($this->all()['settings'] ?? []) as $key => $value) {
            if (! isset($types[$key])) {
                continue; // rejected in withValidator
            }
            $escaped = 'settings.'.str_replace('.', '\\.', $key);
            $rules[$escaped] = match ($types[$key]) {
                'boolean' => ['sometimes', 'boolean'],
                'integer' => ['sometimes', 'nullable', 'integer'],
                'decimal' => ['sometimes', 'nullable', 'numeric'],
                'json' => ['sometimes', 'nullable', 'array'],
                'image' => ['sometimes', 'nullable', 'image', 'mimes:png,jpg,jpeg,webp,svg,ico', 'max:2048'],
                'file' => ['sometimes', 'nullable', 'file', 'mimes:pdf,txt,jpg,jpeg,png,webp,ico', 'max:5120'], // final audit: no arbitrary public-disk uploads
                'text' => ['sometimes', 'nullable', 'string', 'max:5000'],
                default => ['sometimes', 'nullable', 'string', 'max:1000'],
            };
        }

        // Key-specific constraints on top of the type rules.
        $specific = [
            'platform.name' => ['string', 'max:100'],
            'platform.default_locale' => [Rule::in(config('askastro.locales', ['en']))],
            'platform.default_currency' => ['string', 'size:3'],
            'platform.timezone' => ['timezone'],
            'commission.default_percent' => ['numeric', 'min:0', 'max:100'],
            'contact.email' => ['nullable', 'email'],
            'email.from_address' => ['nullable', 'email'],
            'email.mailer' => [Rule::in(['log', 'smtp', 'sendmail', 'array'])],
            'email.smtp_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'email.smtp_encryption' => ['nullable', Rule::in(['tls', 'ssl', ''])],
            'otp.expiry_minutes' => ['nullable', 'integer', 'min:1', 'max:60'],
            'otp.max_attempts' => ['nullable', 'integer', 'min:1', 'max:20'],
            'pwa.theme_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{3,8}$/'],
            'pwa.background_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{3,8}$/'],
            'registration.default_role' => [Rule::in(['customer'])], // final audit: never privileged via settings
        ];

        foreach ($specific as $key => $extra) {
            $escaped = 'settings.'.str_replace('.', '\\.', $key);
            if (isset($rules[$escaped])) {
                $rules[$escaped] = ['sometimes', ...$extra];
            }
        }

        foreach (['facebook', 'instagram', 'youtube', 'tiktok', 'x', 'linkedin'] as $network) {
            $escaped = 'settings.social\\.'.$network.'_url';
            if (isset($rules[$escaped])) {
                $rules[$escaped] = ['sometimes', 'nullable', 'url', 'max:1000'];
            }
        }

        return $rules;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $types = app(SettingsService::class)->types();
            foreach (array_keys((array) ($this->all()['settings'] ?? [])) as $key) {
                if (! isset($types[$key])) {
                    $validator->errors()->add("settings.{$key}", __('app.admin.setting_not_editable'));
                }
            }
        });
    }

    /**
     * Normalized settings: numeric commission cast server-side, currency
     * upper-cased, files passed through for SettingsService::updateMany.
     *
     * @return array<string, mixed>
     */
    public function normalizedSettings(): array
    {
        $settings = (array) $this->validated('settings');

        if (array_key_exists('commission.default_percent', $settings)
            && is_numeric($settings['commission.default_percent'])) {
            $value = $settings['commission.default_percent'] + 0;
            $settings['commission.default_percent'] = is_float($value) && floor($value) === $value
                ? (int) $value
                : $value;
        }

        if (isset($settings['platform.default_currency'])) {
            $settings['platform.default_currency'] = strtoupper($settings['platform.default_currency']);
        }

        return $settings;
    }
}
