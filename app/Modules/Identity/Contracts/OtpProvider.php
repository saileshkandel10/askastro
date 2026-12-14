<?php

namespace App\Modules\Identity\Contracts;

use App\Modules\Identity\Exceptions\OtpUnavailableException;

/**
 * Integration point for a real SMS/OTP provider (e.g. a Nepali SMS gateway).
 * Implementations receive the plaintext code exactly once and must deliver
 * it out-of-band; they must never return it to the client or log it.
 * Register the implementation class in config('askastro.otp_providers')
 * under the key an admin stores in the otp.provider setting; the encrypted
 * otp.api_key setting is passed to the constructor as ['api_key' => ...,
 * 'sender_id' => ...] when the class is resolved by OtpService.
 */
interface OtpProvider
{
    /** @throws OtpUnavailableException when delivery is impossible */
    public function send(string $phone, string $code, string $purpose, ?string $locale = null): void;
}
