<?php

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Contracts\OtpProvider;
use App\Modules\Identity\Exceptions\OtpUnavailableException;

/** Default when no OTP provider is configured: always unavailable (no fake OTP). */
class NullOtpProvider implements OtpProvider
{
    public function send(string $phone, string $code, string $purpose, ?string $locale = null): void
    {
        throw new OtpUnavailableException(__('auth.otp.unavailable'));
    }
}
