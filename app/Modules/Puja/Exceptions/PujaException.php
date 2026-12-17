<?php

namespace App\Modules\Puja\Exceptions;

use RuntimeException;

/** Domain error with a stable machine code for API envelopes. */
class PujaException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}
