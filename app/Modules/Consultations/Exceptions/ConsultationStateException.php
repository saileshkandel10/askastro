<?php

namespace App\Modules\Consultations\Exceptions;

use RuntimeException;

/**
 * Invalid consultation state transition (or a state-dependent rule such as
 * activating a scheduled session outside its start window). Controllers
 * should map this to HTTP 422.
 */
class ConsultationStateException extends RuntimeException
{
    public function __construct(
        public readonly ?string $fromState = null,
        public readonly ?string $toState = null,
        ?string $message = null,
    ) {
        parent::__construct($message ?? "Invalid consultation transition from [{$fromState}] to [{$toState}].");
    }
}
