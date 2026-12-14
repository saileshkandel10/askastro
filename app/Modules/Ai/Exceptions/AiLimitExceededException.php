<?php

namespace App\Modules\Ai\Exceptions;

use RuntimeException;

/** Daily cap / allowance limit reached (HTTP 429). */
class AiLimitExceededException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode = 'daily_cap_reached',
        string $message = 'Daily AI message limit reached.',
    ) {
        parent::__construct($message);
    }
}
