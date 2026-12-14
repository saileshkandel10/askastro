<?php

namespace App\Modules\Ai\Services;

use App\Modules\Settings\Services\SettingsService;

/**
 * Database-driven AI Astro configuration (admin panel, ai.* keys in the
 * existing Settings system). The API key is an encrypted setting and is
 * never exposed to Vue, API responses or logs. Defaults are safe: the
 * feature ships disabled and unconfigured.
 */
class AiSettings
{
    /**
     * key => [default, type, is_encrypted, label, description]
     * Shared by AiSeeder so seeded defaults and code defaults cannot drift.
     */
    public const DEFINITIONS = [
        'ai.enabled' => [false, 'boolean', false, 'AI Astro enabled', 'Global on/off switch. When off, chat returns feature_unavailable.'],
        'ai.provider' => ['openai_compatible', 'string', false, 'AI provider', 'openai_compatible (any OpenAI-compatible chat completions API).'],
        'ai.base_url' => ['https://api.openai.com/v1', 'string', false, 'AI base URL', 'Base URL of the OpenAI-compatible API; /chat/completions is appended.'],
        'ai.api_key' => ['', 'string', true, 'AI API key', 'Encrypted at rest; never exposed publicly. Empty = AI unconfigured.'],
        'ai.model' => ['gpt-4o-mini', 'string', false, 'AI model', 'Model name sent to the provider. Change when using another provider/base URL.'],
        'ai.system_prompt' => [
            'You are ASK ASTRO AI, a knowledgeable and compassionate Vedic astrology assistant for a Nepal-first audience. Explain astrological concepts clearly and practically, in the language requested.',
            'text', false, 'System prompt', 'Base system prompt. A non-removable safeguard suffix is always appended in code.',
        ],
        'ai.prompt_en' => ['Reply in English.', 'text', false, 'Language prompt (English)', ''],
        'ai.prompt_ne' => ['Reply in Nepali (Devanagari script).', 'text', false, 'Language prompt (Nepali)', ''],
        'ai.prompt_hi' => ['Reply in Hindi (Devanagari script).', 'text', false, 'Language prompt (Hindi)', ''],
        'ai.temperature' => [0.7, 'decimal', false, 'Temperature', '0 to 2.'],
        'ai.max_tokens' => [800, 'integer', false, 'Max completion tokens', ''],
        'ai.max_message_chars' => [2000, 'integer', false, 'Max message characters', ''],
        'ai.daily_cap' => [50, 'integer', false, 'Daily message cap per user', 'Hard cap across free/subscription/paid. 0 = no cap.'],
        'ai.price_per_message_paisa' => [500, 'integer', false, 'Price per message (paisa)', 'Charged from the wallet after the free allowance / subscription. 0 = free.'],
        'ai.free_daily_allowance' => [3, 'integer', false, 'Free messages per day', 'Per user, Asia/Kathmandu day.'],
        'ai.subscription_enabled' => [true, 'boolean', false, 'Subscriptions enabled', ''],
        'ai.cost_per_1k_tokens_paisa' => [0, 'integer', false, 'Estimated provider cost per 1k tokens (paisa)', 'For admin cost analytics only. Set from your provider pricing.'],
    ];

    public function __construct(private readonly SettingsService $settings) {}

    private function get(string $key): mixed
    {
        return $this->settings->get($key, self::DEFINITIONS[$key][0] ?? null);
    }

    public function enabled(): bool
    {
        return (bool) $this->get('ai.enabled');
    }

    public function provider(): string
    {
        $provider = (string) $this->get('ai.provider');

        return $provider !== '' ? $provider : 'openai_compatible';
    }

    public function baseUrl(): string
    {
        return rtrim(trim((string) $this->get('ai.base_url')), '/');
    }

    /** Server-side only. Never put this in a response, view or log. */
    public function apiKey(): string
    {
        return trim((string) $this->get('ai.api_key'));
    }

    public function model(): string
    {
        return trim((string) $this->get('ai.model'));
    }

    public function isConfigured(): bool
    {
        return $this->apiKey() !== '' && $this->baseUrl() !== '' && $this->model() !== '';
    }

    /** Available to users: admin-enabled AND provider credentials present. */
    public function isAvailable(): bool
    {
        return $this->enabled() && $this->isConfigured();
    }

    public function systemPrompt(): string
    {
        return trim((string) $this->get('ai.system_prompt'));
    }

    public function languagePrompt(string $language): string
    {
        $key = in_array($language, ['en', 'ne', 'hi'], true) ? "ai.prompt_{$language}" : 'ai.prompt_en';

        return trim((string) $this->get($key));
    }

    public function temperature(): float
    {
        return max(0.0, min(2.0, (float) $this->get('ai.temperature')));
    }

    public function maxTokens(): int
    {
        return max(1, (int) $this->get('ai.max_tokens'));
    }

    public function maxMessageChars(): int
    {
        return max(1, (int) $this->get('ai.max_message_chars'));
    }

    public function dailyCap(): int
    {
        return max(0, (int) $this->get('ai.daily_cap'));
    }

    public function pricePerMessagePaisa(): int
    {
        return max(0, (int) $this->get('ai.price_per_message_paisa'));
    }

    public function freeDailyAllowance(): int
    {
        return max(0, (int) $this->get('ai.free_daily_allowance'));
    }

    public function subscriptionEnabled(): bool
    {
        return (bool) $this->get('ai.subscription_enabled');
    }

    public function costPer1kTokensPaisa(): int
    {
        return max(0, (int) $this->get('ai.cost_per_1k_tokens_paisa'));
    }

    /** Estimated provider cost for a token count (analytics only). */
    public function estimatedCostPaisa(?int $totalTokens): int
    {
        if (! $totalTokens || $this->costPer1kTokensPaisa() === 0) {
            return 0;
        }

        return (int) round($totalTokens * $this->costPer1kTokensPaisa() / 1000);
    }

    /** @return array<string, mixed> safe for admin UI/API (secret masked) */
    public function adminArray(): array
    {
        return [
            'enabled' => $this->enabled(),
            'provider' => $this->provider(),
            'base_url' => $this->baseUrl(),
            'api_key_configured' => $this->apiKey() !== '',
            'model' => $this->model(),
            'system_prompt' => $this->systemPrompt(),
            'prompt_en' => $this->languagePrompt('en'),
            'prompt_ne' => $this->languagePrompt('ne'),
            'prompt_hi' => $this->languagePrompt('hi'),
            'temperature' => $this->temperature(),
            'max_tokens' => $this->maxTokens(),
            'max_message_chars' => $this->maxMessageChars(),
            'daily_cap' => $this->dailyCap(),
            'price_per_message_paisa' => $this->pricePerMessagePaisa(),
            'free_daily_allowance' => $this->freeDailyAllowance(),
            'subscription_enabled' => $this->subscriptionEnabled(),
            'cost_per_1k_tokens_paisa' => $this->costPer1kTokensPaisa(),
            'configured' => $this->isConfigured(),
            'available' => $this->isAvailable(),
        ];
    }
}
