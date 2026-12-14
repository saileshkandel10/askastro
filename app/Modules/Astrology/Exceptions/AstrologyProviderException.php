<?php

namespace App\Modules\Astrology\Exceptions;

use RuntimeException;

/**
 * A provider could not produce a real result (unconfigured, network or
 * API failure, unusable response). Callers must surface an honest error
 * or an explicitly-configured fallback — never fabricated data.
 */
class AstrologyProviderException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $provider = 'unknown',
        public readonly bool $notConfigured = false,
    ) {
        parent::__construct($message);
    }

    public static function notConfigured(string $provider): self
    {
        return new self("Astrology provider '{$provider}' is not configured.", $provider, true);
    }
}
