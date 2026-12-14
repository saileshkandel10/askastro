<?php

namespace App\Modules\Live\Exceptions;

use RuntimeException;

/** Invalid live-session state transition / action for the current state. Maps to HTTP 422. */
class LiveStateException extends RuntimeException
{
    public function __construct(string $message)
    {
        parent::__construct($message);
    }
}
