<?php

namespace App\Modules\Astrology\Services;

use App\Modules\Astrology\Astronomy\Ayanamsa;
use App\Modules\Settings\Services\SettingsService;

/**
 * Database-driven astrology configuration (admin panel). The external
 * API key is an encrypted setting and is never exposed to the frontend.
 */
class AstrologySettings
{
    public function __construct(private readonly SettingsService $settings) {}

    /** builtin | vedicastroapi */
    public function provider(): string
    {
        $provider = (string) $this->settings->get('astrology.provider', 'builtin');

        return in_array($provider, ['builtin', 'vedicastroapi'], true) ? $provider : 'builtin';
    }

    public function ayanamsa(): string
    {
        $ayanamsa = (string) $this->settings->get('astrology.ayanamsa', 'lahiri');

        return Ayanamsa::isSupported($ayanamsa) ? $ayanamsa : 'lahiri';
    }

    /** north | south */
    public function chartStyle(): string
    {
        return $this->settings->get('astrology.chart_style', 'north') === 'south' ? 'south' : 'north';
    }

    public function cacheTtlMinutes(): int
    {
        return max(0, (int) $this->settings->get('astrology.cache_ttl_minutes', 1440));
    }

    /** Only fall back to the built-in engine when an admin explicitly allows it. */
    public function fallbackToBuiltin(): bool
    {
        return (bool) $this->settings->get('astrology.fallback_to_builtin', false);
    }

    public function kundliPricePaisa(): int
    {
        return max(0, (int) $this->settings->get('astrology.kundli_price_paisa', 0));
    }

    public function matchmakingPricePaisa(): int
    {
        return max(0, (int) $this->settings->get('astrology.matchmaking_price_paisa', 0));
    }

    /** standard | detailed */
    public function reportTemplate(): string
    {
        return $this->settings->get('astrology.report_template', 'standard') === 'detailed'
            ? 'detailed' : 'standard';
    }

    public function externalApiKey(): string
    {
        return trim((string) $this->settings->get('astrology.vedicastroapi_key', ''));
    }

    public function externalBaseUrl(): string
    {
        $url = trim((string) $this->settings->get('astrology.vedicastroapi_base_url', ''));

        return $url !== '' ? $url : 'https://api.vedicastroapi.com/v3-json';
    }

    /** @return array<string, mixed> safe for admin UI (secret masked) */
    public function adminArray(): array
    {
        return [
            'provider' => $this->provider(),
            'ayanamsa' => $this->ayanamsa(),
            'chart_style' => $this->chartStyle(),
            'cache_ttl_minutes' => $this->cacheTtlMinutes(),
            'fallback_to_builtin' => $this->fallbackToBuiltin(),
            'kundli_price_paisa' => $this->kundliPricePaisa(),
            'matchmaking_price_paisa' => $this->matchmakingPricePaisa(),
            'report_template' => $this->reportTemplate(),
            'vedicastroapi_configured' => $this->externalApiKey() !== '',
            'vedicastroapi_base_url' => $this->externalBaseUrl(),
        ];
    }
}
