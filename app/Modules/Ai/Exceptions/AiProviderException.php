<?php

namespace App\Modules\Ai\Exceptions;

use RuntimeException;

/**
 * AI provider failure with a stable machine code. Controllers map this to
 * 502 provider_error (or the specific status carried here). The message is
 * safe to show: it never contains the API key or the raw provider payload.
 */
class AiProviderException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode = 'provider_error',
        string $message = 'The AI provider could not complete the request.',
        public readonly int $httpStatus = 502,
    ) {
        parent::__construct($message);
    }
}
