<?php

namespace App\Modules\Finance\Exceptions;

use RuntimeException;

class ProviderNotConfiguredException extends RuntimeException
{
    public function __construct(public readonly string $provider)
    {
        parent::__construct("Payment provider [{$provider}] is not configured.");
    }
}
