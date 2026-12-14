<?php

namespace App\Modules\Finance\Exceptions;

use RuntimeException;

class InsufficientFundsException extends RuntimeException
{
    public function __construct(string $bucket = 'available')
    {
        parent::__construct("Insufficient {$bucket} balance.");
    }
}
