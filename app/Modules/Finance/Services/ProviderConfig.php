<?php

namespace App\Modules\Finance\Services;

use App\Modules\Settings\Services\SettingsService;

/**
 * Provider credentials: encrypted DB settings win, env/config is fallback.
 * Secrets are only ever read server-side here.
 */
class ProviderConfig
{
    public const PROVIDERS = ['esewa', 'khalti', 'fonepay', 'connectips', 'manual', 'stripe'];

    public function __construct(private readonly SettingsService $settings) {}

    public function get(string $provider, string $field, mixed $default = null): mixed
    {
        $fromSettings = $this->settings->get("finance.provider.{$provider}.{$field}");
        if ($fromSettings !== null && $fromSettings !== '') {
            return $fromSettings;
        }

        return config("finance.providers.{$provider}.{$field}", $default);
    }

    public function enabled(string $provider): bool
    {
        $value = $this->settings->get("finance.provider.{$provider}.enabled");
        if ($value === null) {
            $value = config("finance.providers.{$provider}.enabled", false);
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public function environment(string $provider): string
    {
        return (string) $this->get($provider, 'environment', 'sandbox');
    }

    public function isProduction(string $provider): bool
    {
        return $this->environment($provider) === 'production';
    }
}
