<?php

namespace App\Modules\Ai\Exceptions;

/**
 * AI Astro is disabled by an admin or no provider API key is configured.
 * Controllers return 503 feature_unavailable; no answer is ever fabricated.
 */
class AiNotConfiguredException extends AiProviderException
{
    public function __construct(public readonly string $reason = 'unconfigured')
    {
        parent::__construct(
            'feature_unavailable',
            $reason === 'disabled'
                ? 'AI Astro is currently disabled.'
                : 'AI Astro is not configured yet.',
            503,
        );
    }
}
