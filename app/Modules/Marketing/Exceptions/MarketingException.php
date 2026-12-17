<?php
namespace App\Modules\Marketing\Exceptions;
use RuntimeException;
class MarketingException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message, public readonly int $status = 422)
    { parent::__construct($message); }
}
